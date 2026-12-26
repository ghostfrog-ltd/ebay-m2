<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Scene\Films;
use GhostFrog\YoutubeStudio\Model\Writing\Lines;
use GhostFrog\YoutubeStudio\Model\Writing\Plain;
use GhostFrog\YoutubeStudio\Model\Writing\SceneJson;
use GhostFrog\YoutubeStudio\Model\Writing\SceneList;
use InvalidArgumentException;

/** What each button on an episode does. Every move past a checkpoint comes through here. */
class Actions
{
    public function __construct(
        private readonly Episodes $episodes,
        private readonly Jobs $jobs,
        private readonly Folder $folder,
        private readonly Config $config,
        private readonly Films $films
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
        if (preg_match('/^(add|delete)_scene:(s\d{2,3})$/', $action, $match) === 1) {
            return $this->changeScenes($episode, $match[1], $match[2], $data, $files);
        }
        if ($action === 'generate_film') {
            if ($status !== Workflow::IMAGES) {
                throw new InvalidArgumentException('That is not possible now: the episode has moved on. Refresh the page.');
            }
            $this->save($episode, $data, $files);
            $this->films->paste($id, (string)($data['film_json'] ?? ''));
            return 'The 3D scene is in.';
        }
        if ($action === 'delete_scenes') {
            return $this->deleteScenes($episode, $data, $files);
        }
        $to = Workflow::apply($status, $action);
        // Changes typed in before pressing the button count too.
        $this->save($episode, $data, $files);
        $extra = match ($action) {
            'redo_script' => ['feedback' => self::need($data, 'script_feedback', 'Say what to change in the script.')],
            'redo_shots' => ['feedback' => self::need($data, 'feedback', 'Say what to change.')],
            'new_script' => ['feedback' => null],
            'generate' => $this->scenes($this->episodes->get($id)),
            'publish' => ['published_url' => self::videoUrl((string)($data['published_url'] ?? '')),
                'published_at' => gmdate('Y-m-d H:i:s')],
            'approve_images', 'draft' => ['music' => $this->music($data)],
            default => [],
        };
        if (in_array($action, ['approve_script', 'redo_shots'], true) && Workflow::spoken($episode['kind'])) {
            throw new InvalidArgumentException('Scenes are made on the Scenes tab, with Generate.');
        }
        if ($action === 'approve_script' && Plain::text($this->episodes->get($id)['script']) === '') {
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
        $moving = $action === 'animate' ? self::chosen($data, 'animate') : null;
        if (!$this->episodes->move($id, $status, $to, $extra)) {
            throw new InvalidArgumentException('The episode has just moved on. Refresh the page.');
        }
        if (in_array($status, Workflow::WORKING, true)) {
            $this->jobs->cancel($id);
        }
        switch ($action) {
            case 'generate':
                // They belong to the scenes that were there before.
                $this->episodes->clearPictures($id);
                $this->films->forget($id);
                break;
            case 'redraw':
                $this->episodes->clearPictures($id, $redraw);
                $this->jobs->draw($id, $redraw);
                break;
            case 'animate':
                $this->jobs->animate($id, $moving);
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
            'approve_script' => 'Claude is breaking the script into scenes.',
            'generate' => 'The scenes are made. Give each one its picture.',
            'redo_shots' => 'Claude is planning the shots again.',
            'animate' => 'Making them move. Each one appears here as it is done, so you can leave it running.',
            'redraw' => 'Drawing new pictures.', 'approve_images' => 'Pictures approved. The video is being made.',
            'draft' => 'A draft is being made, with a card wherever a picture is missing.',
            'rerender' => 'The video is being made again.', 'approve_final' => 'Approved. It is ready to upload.',
            'publish' => 'Marked as published.', 'review' => 'Review saved.', 'drop' => 'Dropped.',
        ][$action] ?? 'Done.';
    }

    /** @param string[] $ids Every scene, in the order wanted. */
    public function order(int $id, array $ids): void
    {
        $episode = $this->episodes->get($id);
        if ($episode['status'] !== Workflow::IMAGES) {
            throw new InvalidArgumentException('That is not possible now: the episode has moved on. Refresh the page.');
        }
        $this->episodes->change($id, ['shot_list' => SceneList::order($episode['shot_list'], $ids)]);
    }

    /** The scenes in what was pasted from Claude. Nothing is changed when something is wrong with it. */
    private function scenes(array $episode): array
    {
        if (!Workflow::spoken($episode['kind'])) {
            throw new InvalidArgumentException('This is for videos with people talking or one voice.');
        }
        $made = SceneJson::read((string)$episode['scene_json'], (string)$episode['script'], $episode['cast_list'], $this->config->voice());
        return ['shot_list' => $made['shots'], 'cast_list' => $made['cast'], 'error' => null] + ($made['style'] === null ? [] : ['style_words' => $made['style']]);
    }

    /** Adds a scene after another, or takes one out, with what was typed in the others kept. */
    private function changeScenes(array $episode, string $what, string $shotId, array $data, array $files): string
    {
        $id = (int)$episode['episode_id'];
        if ($episode['status'] !== Workflow::IMAGES) {
            throw new InvalidArgumentException('That is not possible now: the episode has moved on. Refresh the page.');
        }
        $this->save($episode, $data, $files);
        $shots = $this->episodes->get($id)['shot_list'];
        if ($what === 'add') {
            [$shots] = SceneList::add($shots, $shotId);
            $this->episodes->change($id, ['shot_list' => $shots]);
            return 'Scene added. Say what happens in it and give it a picture.';
        }
        [$shots, $heir] = SceneList::remove($shots, $shotId);
        if ($shots === []) {
            return $this->deleteScenes($episode, [], []);
        }
        $this->episodes->change($id, ['shot_list' => $shots]);
        $heir === null ? $this->episodes->forgetPictures($id, $shotId) : $this->episodes->handOver($id, $shotId, $heir);
        return 'Scene deleted.';
    }

    /** Every scene, with the pictures and the 3D made for them, so that nothing of them turns up in new ones. */
    private function deleteScenes(array $episode, array $data, array $files): string
    {
        $id = (int)$episode['episode_id'];
        if ($episode['status'] !== Workflow::IMAGES) {
            throw new InvalidArgumentException('That is not possible now: the episode has moved on. Refresh the page.');
        }
        $this->save($episode, $data, $files);
        $this->episodes->change($id, ['shot_list' => []]);
        $this->episodes->clearPictures($id);
        $this->films->forget($id);
        return 'All the scenes are deleted.';
    }

    private function save(array $episode, array $data, array $files): string
    {
        $id = (int)$episode['episode_id'];
        if ($episode['status'] !== Workflow::TOPIC && is_array($data['about'] ?? null)) {
            $this->episodes->changeAbout($id, $data['about']);
        }
        if (in_array($episode['status'], Workflow::SCRIPTING, true)) {
            $this->saveScript($episode, $data);
        }
        switch ($episode['status']) {
            case Workflow::TOPIC:
                if (isset($data['working_title'])) {
                    $this->episodes->changeBrief($id, $data);
                }
                break;
            case Workflow::IMAGES:
                $this->savePictures($episode, $data, $files);
                if (isset($data['film_json'])) {
                    $this->films->keep($id, (string)$data['film_json']);
                }
                break;
        }
        return 'Saved.';
    }

    private function saveScript(array $episode, array $data): void
    {
        $title = trim((string)($data['working_title'] ?? ''));
        $change = $title === '' ? [] : ['working_title' => mb_substr($title, 0, 255)];
        if (isset($data['script'])) {
            $change['script'] = trim(str_replace("\r\n", "\n", (string)$data['script']));
        }
        if (isset($data['scene_json'])) {
            $change['scene_json'] = mb_substr(trim((string)$data['scene_json']), 0, 500000) ?: null;
        }
        $change += $this->episodes->ownPrompts($data);
        if (isset($data['cast']) && Workflow::spoken($episode['kind'])) {
            $change['cast_list'] = Lines::cast((array)$data['cast'], Lines::parse($change['script'] ?? (string)$episode['script']));
        }
        if ($change !== []) {
            $this->episodes->change((int)$episode['episode_id'], $change);
        }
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
            if (($shot['added'] ?? false) && isset($typed['said'])) {
                $shots[$i] = SceneList::say($shots[$i], (string)$typed['said'], (float)($typed['seconds'] ?? $shot['seconds'] ?: 4), $episode['cast_list'], $this->config->voice());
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
            $this->jobs->again($id);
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
    private static function chosen(array $data, string $field = 'redraw'): array
    {
        $shots = array_values(array_filter(array_map('strval', (array)($data[$field] ?? []))));
        return $shots !== [] ? $shots : throw new InvalidArgumentException('Tick the shots first.');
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
