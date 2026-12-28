<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Rendering;

use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Workflow;
use GhostFrog\YoutubeStudio\Model\Writing\ClipList;
use GhostFrog\YoutubeStudio\Model\Writing\ShotList;
use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/** Queues work for the renderer and moves an episode on when it is done. */
class Jobs
{
    public const TABLE = 'ghostfrog_yt_render_job';
    private const QUEUED = 'queued';
    private const RUNNING = 'running';
    private const DONE = 'done';
    private const FAILED = 'failed';
    private const CANCELLED = 'cancelled';
    /** The renderer reports at least every few seconds while it works. */
    private const SILENT_SECONDS = 900;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Episodes $episodes,
        private readonly JobSpec $spec,
        private readonly Folder $folder,
        private readonly LoggerInterface $logger
    ) {
    }

    /** Starts the pictures, or goes straight on when no shot needs one or you make them yourself. */
    public function draw(int $episodeId, ?array $only = null): void
    {
        $episode = $this->episodes->get($episodeId);
        $job = $this->spec->images($episode, $only);
        if ($job['shots'] === [] || $episode['pictures'] === Workflow::OWN) {
            $this->episodes->move($episodeId, Workflow::DRAWING, Workflow::IMAGES);
            return;
        }
        $this->start($episodeId, $job);
    }

    /** Makes what is left of one stage of the clips. */
    public function clips(int $episodeId, string $stage): void
    {
        $job = $this->spec->clips($this->episodes->get($episodeId), $this->episodes->pictures($episodeId), $stage);
        if ($job['clips'] === []) {
            $this->episodes->move($episodeId, Workflow::DRAWING, Workflow::IMAGES);
            return;
        }
        $this->start($episodeId, $job);
    }

    /** Scenes that would sit still in the video. @return string[] Shot IDs. */
    public function still(array $episode, array $pictures): array
    {
        $clips = ClipList::all($episode, $pictures);
        return array_column(array_filter($episode['shot_list'], static fn(array $shot): bool => ClipList::wants($shot, $pictures)
            && ShotList::still($shot, $pictures) !== null && ClipList::finished($clips, $shot['id']) === []), 'id');
    }

    /** Starts again what the Mac was doing when it stopped. */
    public function again(int $episodeId): void
    {
        $kind = $this->latest($episodeId)['kind'] ?? '';
        match (true) {
            $kind === JobSpec::MIX => $this->mix($episodeId),
            $kind === JobSpec::RENDER => $this->render($episodeId),
            in_array($kind, [...ClipList::STAGES, ClipList::WHOLE], true) => $this->clips($episodeId, $kind),
            default => $this->draw($episodeId),
        };
    }

    public function render(int $episodeId): void
    {
        $episode = $this->episodes->get($episodeId);
        if ($episode['shot_list'] === []) {
            throw new RuntimeException('There is no shot list yet.');
        }
        $this->start($episodeId, $this->spec->render($episode, $this->episodes->pictures($episodeId)));
    }

    /** Puts the sound to the picture there is. */
    public function mix(int $episodeId): void
    {
        $this->start($episodeId, $this->spec->mix($this->episodes->get($episodeId)));
    }

    /** Shots that need a picture and have none picked. @return string[] */
    public function missing(array $episode, array $pictures): array
    {
        return array_column(array_filter($episode['shot_list'], static fn(array $shot): bool => ShotList::needsImage($shot)
            && ShotList::picked($shot, $pictures) === null), 'id');
    }

    public function cancel(int $episodeId): void
    {
        $db = $this->resource->getConnection();
        foreach ($this->open($episodeId) as $job) {
            $this->folder->cancel((int)$job['job_id']);
            $db->update($this->table(), ['status' => self::CANCELLED, 'finished_at' => gmdate('Y-m-d H:i:s')],
                ['job_id = ?' => $job['job_id']]);
        }
    }

    public function latest(int $episodeId): ?array
    {
        $db = $this->resource->getConnection();
        return $db->fetchRow($db->select()->from($this->table())->where('episode_id = ?', $episodeId)
            ->order('job_id DESC')->limit(1)) ?: null;
    }

    /** Reads what the renderer has written since last time. Safe to call from a page and cron at once. */
    public function sync(): void
    {
        foreach ($this->open() as $job) {
            try {
                $this->read($job);
            } catch (Throwable $error) {
                $this->logger->warning('GhostFrog YouTube Studio job ' . $job['job_id'] . ': ' . $error->getMessage());
                $this->finish($job, self::FAILED, $error->getMessage());
            }
        }
    }

    private function read(array $job): void
    {
        $status = $this->folder->status((int)$job['job_id']);
        if ($status === null) {
            return;
        }
        $state = (string)($status['state'] ?? '');
        // Each clip takes minutes, so it is taken in as soon as it is there, whatever happens to the rest.
        $this->keep($job, (array)($status['result']['clips'] ?? []));
        if ($state === self::DONE) {
            $this->collect($job, (array)($status['result'] ?? []));
        } elseif ($state === self::FAILED) {
            $this->finish($job, self::FAILED, (string)($status['message'] ?? 'The renderer failed.'));
        } elseif (time() - (int)($status['updated_at'] ?? 0) > self::SILENT_SECONDS
            && !$this->folder->waiting((int)$job['job_id']) && !Standing::off($this->folder->renderer())) {
            // Only when the renderer is on. Stopped, it carries on with this once it is started again.
            $this->finish($job, self::FAILED, 'The renderer got stuck on this. Try again.');
        } else {
            $this->resource->getConnection()->update($this->table(), [
                'status' => self::RUNNING, 'progress' => (int)min(99, max(0, round(100 * (float)($status['progress'] ?? 0)))),
                'log' => mb_substr((string)($status['message'] ?? ''), 0, 2000),
                'started_at' => $job['started_at'] ?? gmdate('Y-m-d H:i:s'),
            ], ['job_id = ?' => $job['job_id'], 'status IN (?)' => [self::QUEUED, self::RUNNING]]);
        }
    }

    private function collect(array $job, array $result): void
    {
        $id = (int)$job['episode_id'];
        if (in_array($job['kind'], [JobSpec::RENDER, JobSpec::MIX], true)) {
            // Without its sound yet, it is not a video to watch or approve.
            $video = isset($result['picture']) ? null : $this->folder->accept($id, (string)($result['video'] ?? ''));
            if ($this->finish($job, self::DONE, (string)($result['summary'] ?? 'Done.'))) {
                $this->episodes->move($id, Workflow::RENDERING, Workflow::FINAL, ['output_path' => $video]);
            }
            return;
        }
        if (in_array($job['kind'], [...ClipList::STAGES, ClipList::WHOLE], true)) {
            if ($this->finish($job, self::DONE, count(array_unique(array_column((array)($result['clips'] ?? []), 'shot'))) . ' made.')) {
                $this->episodes->move($id, Workflow::DRAWING, Workflow::IMAGES);
            }
            return;
        }
        $pictures = [];
        foreach ((array)($result['images'] ?? []) as $image) {
            $pictures[] = [(string)$image['shot'], $this->folder->accept($id, (string)$image['path']), (string)$image['prompt']];
        }
        if ($this->finish($job, self::DONE, count($pictures) . ' pictures drawn.')) {
            foreach ($pictures as [$shot, $path, $prompt]) {
                $this->episodes->addPicture($id, $shot, $path, $prompt);
            }
            $this->episodes->move($id, Workflow::DRAWING, Workflow::IMAGES);
        }
    }

    private function keep(array $job, array $clips): void
    {
        if ($clips === []) {
            return;
        }
        $id = (int)$job['episode_id'];
        $have = array_column(array_merge(...array_values($this->episodes->pictures($id)) ?: [[]]), 'path');
        foreach ($clips as $clip) {
            $path = $this->folder->accept($id, (string)$clip['path']);
            if (!in_array($path, $have, true)) {
                $this->episodes->addPicture($id, (string)$clip['shot'], $path, (string)$clip['prompt'], ClipList::KEPT_AS[$clip['stage'] ?? $job['kind']]);
            }
        }
    }

    private function start(int $episodeId, array $job): void
    {
        $this->cancel($episodeId);
        $db = $this->resource->getConnection();
        $db->insert($this->table(), ['episode_id' => $episodeId, 'kind' => $job['kind'], 'status' => self::QUEUED,
            'created_at' => gmdate('Y-m-d H:i:s')]);
        $jobId = (int)$db->lastInsertId($this->table());
        $this->folder->queue($jobId, $job);
    }

    /** @return bool False when something else finished or cancelled it first. */
    private function finish(array $job, string $status, string $log): bool
    {
        $first = $this->resource->getConnection()->update($this->table(), ['status' => $status,
            'log' => mb_substr($log, 0, 2000), 'finished_at' => gmdate('Y-m-d H:i:s')]
            + ($status === self::DONE ? ['progress' => 100] : []),
            ['job_id = ?' => $job['job_id'], 'status IN (?)' => [self::QUEUED, self::RUNNING]]) > 0;
        if ($first && $status === self::FAILED) {
            $this->episodes->failed((int)$job['episode_id'],
                in_array($job['kind'], [JobSpec::RENDER, JobSpec::MIX], true) ? Workflow::RENDERING : Workflow::DRAWING, $log);
        }
        return $first;
    }

    private function open(?int $episodeId = null): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->table())->where('status IN (?)', [self::QUEUED, self::RUNNING]);
        return $db->fetchAll($episodeId === null ? $select : $select->where('episode_id = ?', $episodeId));
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
