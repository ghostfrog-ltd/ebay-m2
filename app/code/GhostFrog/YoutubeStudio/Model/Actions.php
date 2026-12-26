<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Rendering\JobSpec;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
use GhostFrog\YoutubeStudio\Model\Writing\Lines;
use GhostFrog\YoutubeStudio\Model\Writing\StoryShots;
use InvalidArgumentException;

/** What each button on an episode does. Every move past a checkpoint comes through here. */
class Actions
{
    public function __construct(
        private readonly Episodes $episodes,
        private readonly Jobs $jobs,
        private readonly Folder $folder,
        private readonly Scenes $scenes,
        private readonly JobSpec $spec
    ) {
    }

    /**
     * @param array $data The form, as posted.
     * @param array $files Uploaded pictures, shot ID => file.
     * @return string What to tell the person.
     */
    public function run(int $id, string $action, array $data, array $files = []): string
    {
        $episode = $this->episodes->get($id);
        $status = (string)$episode['status'];
        if ($action === 'save') {
            return $this->save($episode, $data, $files);
        }
        if ($action === 'retry') {
            return $this->retry($episode);
        }
        $to = Workflow::apply($status, $action);
        // Changes typed in before pressing the button count too.
        $this->save($episode, $data, $files);
        $extra = match ($action) {
            'redo_script', 'redo_shots' => ['feedback' => self::need($data, 'feedback', 'Say what to change.')],
            'new_script' => ['feedback' => null],
            'publish' => ['published_url' => self::videoUrl((string)($data['published_url'] ?? '')),
                'published_at' => gmdate('Y-m-d H:i:s')],
            'approve_images', 'draft' => ['music' => $this->music($data)],
            default => [],
        };
        if ($action === 'approve_script' && trim((string)$this->episodes->get($id)['script']) === '') {
            throw new InvalidArgumentException('The script is empty.');
        }
        // A draft may have pictures missing, but it can never be approved for upload.
        if ($action === 'approve_images' || $action === 'approve_final') {
            $missing = $this->jobs->missing($this->episodes->get($id), $this->episodes->pictures($id));
            if ($missing !== []) {
                throw new InvalidArgumentException('These shots have no picture yet: ' . implode(', ', $missing)
                    . '. Draw them or add your own.');
            }
        }
        $redraw = $action === 'redraw' ? self::chosen($data) : null;
        if (!$this->episodes->move($id, $status, $to, $extra)) {
            throw new InvalidArgumentException('The episode has just moved on. Refresh the page.');
        }
        if (in_array($status, Workflow::WORKING, true)) {
            $this->jobs->cancel($id);
        }
        switch ($action) {
            case 'redraw':
                $this->episodes->clearPictures($id, $redraw);
                $this->jobs->draw($id, $redraw);
                break;
            case 'approve_images':
            case 'draft':
            case 'rerender':
                $this->jobs->render($id);
                break;
            case 'review':
                $this->review($id, $data);
                break;
        }
        return [
            'approve_topic' => 'Topic approved. Claude is writing the script; it takes a few minutes.',
            'redo_script' => 'Claude is changing the script.', 'new_script' => 'Claude is writing a new script.',
            'approve_script' => 'Script approved. Claude is planning the shots.',
            'redo_shots' => 'Claude is planning the shots again.',
            'redraw' => 'Drawing new pictures.', 'approve_images' => 'Pictures approved. The video is being made.',
            'draft' => 'A draft is being made, with a card wherever a picture is missing.',
            'rerender' => 'The video is being made again.', 'approve_final' => 'Approved. It is ready to upload.',
            'publish' => 'Marked as published.', 'review' => 'Review saved.', 'drop' => 'Dropped.',
        ][$action] ?? 'Done.';
    }

    /** Starts a 3D scene for a shot, from what the plan says it shows. @return int The scene. */
    public function scene(int $id, string $shotId, array $data, array $files = []): int
    {
        $episode = $this->episodes->get($id);
        if ($episode['status'] !== Workflow::IMAGES) {
            throw new InvalidArgumentException('That is not possible now: the episode has moved on. Refresh the page.');
        }
        $this->save($episode, $data, $files);
        $episode = $this->episodes->get($id);
        foreach ($episode['shot_list'] as $i => $shot) {
            if ($shot['id'] === $shotId) {
                $seconds = StoryShots::seconds($shot);
                while ($episode['shot_list'][++$i]['joined'] ?? false) {
                    $seconds += StoryShots::seconds($episode['shot_list'][$i]);
                }
                return $this->scenes->create($this->spec->scene($shot, $episode), $seconds + 0.5,
                    $episode['format'] !== Workflow::SHORT, $id, $shotId);
            }
        }
        throw new InvalidArgumentException('That shot does not exist.');
    }

    private function save(array $episode, array $data, array $files): string
    {
        $id = (int)$episode['episode_id'];
        switch ($episode['status']) {
            case Workflow::TOPIC:
                if (isset($data['working_title'])) {
                    $this->episodes->changeBrief($id, $data);
                }
                break;
            case Workflow::SCRIPT:
                $change = isset($data['working_title']) && trim((string)$data['working_title']) !== ''
                    ? ['working_title' => mb_substr(trim((string)$data['working_title']), 0, 255)] : [];
                if (isset($data['script'])) {
                    $change['script'] = trim(str_replace("\r\n", "\n", (string)$data['script']));
                }
                foreach (['writer_prompt', 'editor_prompt'] as $prompt) {
                    if (isset($data[$prompt])) {
                        $change[$prompt] = $this->episodes->ownPrompt($prompt, $data[$prompt]);
                    }
                }
                if (isset($data['cast']) && Workflow::spoken($episode['kind'])) {
                    $change['cast_list'] = Lines::cast((array)$data['cast'], Lines::parse($change['script'] ?? (string)$episode['script']));
                }
                if ($change !== []) {
                    $this->episodes->change($id, $change);
                }
                break;
            case Workflow::IMAGES:
                $this->savePictures($episode, $data, $files);
                break;
        }
        return 'Saved.';
    }

    private function savePictures(array $episode, array $data, array $files): void
    {
        $id = (int)$episode['episode_id'];
        $shots = $episode['shot_list'];
        foreach ($shots as $i => $shot) {
            $typed = (array)($data['shot'][$shot['id']] ?? []);
            foreach (['screen_text', 'image_prompt', 'moves'] as $field) {
                if (isset($typed[$field])) {
                    $shots[$i][$field] = trim((string)$typed[$field]);
                }
            }
            if (isset($data['pick'][$shot['id']])) {
                $this->episodes->pick($id, $shot['id'], (int)$data['pick'][$shot['id']]);
            }
            if (($files[$shot['id']]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $this->episodes->addPicture($id, $shot['id'], $this->folder->upload($id, $shot['id'], $files[$shot['id']]),
                    null, Episodes::UPLOAD);
            }
        }
        if ($shots !== $episode['shot_list']) {
            $this->episodes->change($id, ['shot_list' => $shots]);
        }
    }

    private function retry(array $episode): string
    {
        $id = (int)$episode['episode_id'];
        if ($episode['error'] === null || !in_array($episode['status'], Workflow::WORKING, true)) {
            throw new InvalidArgumentException('Nothing to try again.');
        }
        $this->episodes->change($id, ['error' => null]);
        if ($episode['status'] === Workflow::DRAWING) {
            $this->jobs->draw($id);
        } elseif ($episode['status'] === Workflow::RENDERING) {
            $this->jobs->render($id);
        }
        return 'Trying again.';
    }

    private function review(int $id, array $data): void
    {
        $number = static fn(string $key): ?float => is_numeric($data[$key] ?? null) ? (float)$data[$key] : null;
        $enjoyed = $number('enjoyed');
        $this->episodes->review($id, $number('views') === null ? null : max(0, (int)$number('views')),
            $number('average_viewed') === null ? null : min(500, max(0, $number('average_viewed'))),
            $enjoyed === null ? null : min(5, max(1, (int)$enjoyed)), trim((string)($data['notes'] ?? '')));
    }

    private function music(array $data): ?string
    {
        $music = (string)($data['music'] ?? '');
        return in_array($music, $this->folder->music(), true) ? $music : null;
    }

    /** Shots ticked for redrawing. */
    private static function chosen(array $data): array
    {
        $shots = array_values(array_filter(array_map('strval', (array)($data['redraw'] ?? []))));
        return $shots !== [] ? $shots : throw new InvalidArgumentException('Tick the shots to draw again.');
    }

    private static function need(array $data, string $key, string $message): string
    {
        $value = trim((string)($data[$key] ?? ''));
        return $value !== '' ? $value : throw new InvalidArgumentException($message);
    }

    public static function videoUrl(string $url): string
    {
        if (preg_match('~^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?v=|shorts/)|youtu\.be/)([\w-]{11})~', trim($url), $match)) {
            return 'https://www.youtube.com/watch?v=' . $match[1];
        }
        throw new InvalidArgumentException('Paste the video\'s YouTube link.');
    }
}
