<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use GhostFrog\YoutubeStudio\Model\Writing\Plain;
use GhostFrog\Youtube\Model\Ideas\Reports;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;

/** Reads and changes episodes and their pictures. */
class Episodes
{
    public const TABLE = 'ghostfrog_yt_episode';
    public const ASSET = 'ghostfrog_yt_episode_asset';
    public const REVIEW = 'ghostfrog_yt_episode_review';
    /** Where a shot's picture came from. */
    public const DRAWN = 'image';
    public const UPLOAD = 'upload';
    private const JSON = ['script_notes', 'sources', 'shot_list', 'cast_list', 'clip_list', 'places', 'mixer'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Reports $reports,
        private readonly Styles $styles,
        private readonly Config $config
    ) {
    }

    public function create(array $data): int
    {
        $row = $this->brief($data) + ['status' => Workflow::SCRIPT, 'niche_id' => (int)($data['niche_id'] ?? 0) ?: null];
        $db = $this->resource->getConnection();
        $db->insert($this->table(), $row);
        return (int)$db->lastInsertId($this->table());
    }

    public function createFromIdea(int $reportId, int $index): int
    {
        $idea = $this->reports->idea($reportId, $index);
        if ($idea === null) {
            throw new InvalidArgumentException('That idea is gone.');
        }
        return $this->create([
            'working_title' => $idea['working_title'], 'format' => $idea['format'], 'niche_id' => $idea['niche_id'],
            'topic' => trim($idea['topic'] . "\n\n" . $idea['angle'] . "\n\nCheck first: " . $idea['check_first']),
        ]);
    }

    /** @return array The episode with its JSON decoded. */
    public function get(int $id): array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from(['e' => $this->table()])
            ->joinLeft(['n' => $this->resource->getTableName('ghostfrog_yt_niche')], 'n.niche_id = e.niche_id',
                ['niche' => 'name', 'niche_brief' => 'brief'])->where('e.episode_id = ?', $id));
        if (!$row) {
            throw new InvalidArgumentException('That episode does not exist.');
        }
        foreach (self::JSON as $field) {
            $row[$field] = json_decode((string)$row[$field], true) ?: [];
        }
        return $row;
    }

    /** @return list<array> Open ones first, newest first. */
    public function all(): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from(['e' => $this->table()], ['episode_id', 'working_title', 'status', 'format',
            'error', 'published_url', 'published_at', 'updated_at'])
            ->joinLeft(['n' => $this->resource->getTableName('ghostfrog_yt_niche')], 'n.niche_id = e.niche_id', ['niche' => 'name'])
            ->joinLeft(['r' => $this->resource->getTableName(self::REVIEW)], 'r.episode_id = e.episode_id',
                ['views', 'average_viewed', 'enjoyed'])
            ->order([new \Magento\Framework\DB\Sql\Expression(
                "FIELD(e.status, 'dropped', 'reviewed', 'published') ASC"), 'e.episode_id DESC']));
    }

    /** Working episodes that have not stopped, oldest first. @return int[] */
    public function waiting(string $status): array
    {
        $db = $this->resource->getConnection();
        return array_map('intval', $db->fetchCol($db->select()->from($this->table(), ['episode_id'])
            ->where('status = ?', $status)->where('error IS NULL')->order('updated_at ASC')));
    }

    /** Moves an episode on if it is still where we think it is, so two clicks or a late job cannot both move it. */
    public function move(int $id, string $from, string $to, array $data = []): bool
    {
        return $this->update($id, ['status' => $to, 'error' => null] + $data, $from);
    }

    public function change(int $id, array $data): void
    {
        $this->update($id, $data);
    }

    /**
     * Changes what an episode is about at any step. What was already made from it stays as it is.
     *
     * @param bool $shape Whether its shape may change too: not once there are scenes made for it.
     */
    public function changeAbout(int $id, array $data, bool $shape = false): void
    {
        $title = mb_substr(trim((string)($data['working_title'] ?? '')), 0, 255);
        $this->update($id, ($title === '' ? [] : ['working_title' => $title]) + [
            'topic' => trim((string)($data['topic'] ?? '')),
        ] + ($shape && isset($data['format']) ? ['format' => self::shape($data)] : []));
    }

    /** The database only, see Removal. */
    public function delete(int $id): void
    {
        $this->resource->getConnection()->delete($this->table(), ['episode_id = ?' => $id]);
    }

    public function failed(int $id, string $step, string $error): void
    {
        $this->update($id, ['error' => mb_substr($error, 0, 2000)], $step);
    }

    /** @return array<string, list<array>> Shot ID => its pictures. */
    public function pictures(int $id): array
    {
        $db = $this->resource->getConnection();
        $pictures = [];
        foreach ($db->fetchAll($db->select()->from($this->resource->getTableName(self::ASSET))
            ->where('episode_id = ?', $id)->order('asset_id ASC')) as $row) {
            $pictures[$row['shot_id']][] = $row;
        }
        return $pictures;
    }

    /** Adds a picture or clip. The first for a shot, and any that was not drawn for you, are picked. */
    public function addPicture(int $id, string $shotId, string $path, ?string $prompt, string $type = self::DRAWN): void
    {
        $own = $type !== self::DRAWN;
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::ASSET);
        $has = (bool)$db->fetchOne($db->select()->from($table, ['asset_id'])->where('episode_id = ?', $id)
            ->where('shot_id = ?', $shotId)->where('picked = 1'));
        $db->insert($table, ['episode_id' => $id, 'shot_id' => $shotId, 'type' => $type,
            'path' => $path, 'prompt' => $prompt, 'picked' => (int)(!$has || $own)]);
        if ($own) {
            $this->pick($id, $shotId, (int)$db->lastInsertId($table));
        }
    }

    public function pick(int $id, string $shotId, int $assetId): void
    {
        $this->resource->getConnection()->update($this->resource->getTableName(self::ASSET),
            ['picked' => new \Magento\Framework\DB\Sql\Expression('asset_id = ' . $assetId)],
            ['episode_id = ?' => $id, 'shot_id = ?' => $shotId]);
    }

    /** Forgets generated pictures, for all shots or the given ones. Your own uploads stay unless the shots change; people and places always keep theirs. */
    public function clearPictures(int $id, ?array $shotIds = null): void
    {
        $where = ['episode_id = ?' => $id];
        if ($shotIds !== null) {
            $where['shot_id IN (?)'] = $shotIds === [] ? [''] : $shotIds;
            $where['type = ?'] = self::DRAWN;
        } else {
            $where[] = "shot_id NOT LIKE 'pe-%' AND shot_id NOT LIKE 'pl-%' AND shot_id <> 'style'";
        }
        $this->resource->getConnection()->delete($this->resource->getTableName(self::ASSET), $where);
    }

    /** The files stay on the disk. */
    public function forgetPictures(int $id, string $shotId): void
    {
        $this->resource->getConnection()->delete($this->resource->getTableName(self::ASSET), ['episode_id = ?' => $id, 'shot_id = ?' => $shotId]);
    }

    /** Forgets what was made for clips. @param string[] $clipIds @param string[]|null $types Only these, or null for everything. */
    public function forgetClips(int $id, array $clipIds, ?array $types = null): void
    {
        if ($clipIds !== []) {
            $this->resource->getConnection()->delete($this->resource->getTableName(self::ASSET),
                ['episode_id = ?' => $id, 'shot_id IN (?)' => $clipIds] + ($types === null ? [] : ['type IN (?)' => $types]));
        }
    }

    /** Gives a shot's pictures to another that was showing them again. */
    public function handOver(int $id, string $from, string $to): void
    {
        $this->resource->getConnection()->update($this->resource->getTableName(self::ASSET), ['shot_id' => $to], ['episode_id = ?' => $id, 'shot_id = ?' => $from]);
    }

    /** Whether a shot uses a file from this folder. */
    public function uses(string $folder): bool
    {
        $db = $this->resource->getConnection();
        return (bool)$db->fetchOne($db->select()->from($this->resource->getTableName(self::ASSET), ['asset_id'])
            ->where('path LIKE ?', addcslashes($folder, '%_\\') . '%')->limit(1));
    }

    public function review(int $id, ?int $views, ?float $averageViewed, ?int $enjoyed, string $notes): void
    {
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName(self::REVIEW), [
            'episode_id' => $id, 'views' => $views, 'average_viewed' => $averageViewed, 'enjoyed' => $enjoyed,
            'notes' => $notes, 'reviewed_at' => gmdate('Y-m-d H:i:s'),
        ], ['views', 'average_viewed', 'enjoyed', 'notes', 'reviewed_at']);
    }

    public function reviewed(int $id): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchRow($db->select()->from($this->resource->getTableName(self::REVIEW))
            ->where('episode_id = ?', $id)) ?: [];
    }

    private function update(int $id, array $data, ?string $from = null): bool
    {
        foreach (self::JSON as $field) {
            if (isset($data[$field]) && is_array($data[$field])) {
                $data[$field] = json_encode($data[$field],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            }
        }
        return $this->resource->getConnection()->update($this->table(),
            $data + ['updated_at' => gmdate('Y-m-d H:i:s')],
            ['episode_id = ?' => $id] + ($from === null ? [] : ['status = ?' => $from])) > 0;
    }

    private function brief(array $data): array
    {
        $title = mb_substr(trim((string)($data['working_title'] ?? '')), 0, 255);
        if ($title === '') {
            throw new InvalidArgumentException('Give the episode a title.');
        }
        return $this->ownPrompts($data) + [
            'working_title' => $title, 'topic' => trim((string)($data['topic'] ?? '')), 'format' => self::shape($data),
            // Every video is people talking over pictures made in Midjourney. How it looks comes with its scenes.
            'kind' => Workflow::STORY, 'pictures' => Workflow::OWN, 'look' => $this->styles->pick(''),
        ];
    }

    private static function shape(array $data): string
    {
        return ($data['format'] ?? '') === Workflow::LONG ? Workflow::LONG : Workflow::SHORT;
    }

    /** The prompts among what was typed, ready to keep. */
    public function ownPrompts(array $data): array
    {
        $own = [];
        foreach (array_keys(Config::PROMPTS) as $which) {
            if (isset($data[$which])) {
                $own[$which] = $this->ownPrompt($which, $data[$which]);
            }
        }
        return $own;
    }

    /** A prompt for this video only. Left as the usual one, it is not kept, so it follows later changes to that. */
    public function ownPrompt(string $which, mixed $typed): ?string
    {
        $usual = $this->config->usualPrompt($which);
        $typed = mb_substr(trim(str_replace("\r\n", "\n", (string)$typed)), 0, 20000);
        // Opened in Magento's editor and left alone, it is still the usual one.
        $words = static fn(string $text): string => trim(preg_replace('/\s+/u', ' ', Plain::text($text)));
        return in_array($words($typed), ['', $words($usual)], true) ? null : $typed;
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
