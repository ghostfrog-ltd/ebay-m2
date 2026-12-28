<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use GhostFrog\YoutubeStudio\Model\Rendering\Ending;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Rendering\JobSpec;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Rendering\Mixer;
use GhostFrog\YoutubeStudio\Model\Rendering\Standing;
use GhostFrog\YoutubeStudio\Model\Rendering\Transitions;
use GhostFrog\YoutubeStudio\Model\Scene\Films;
use GhostFrog\YoutubeStudio\Model\Writing\Assets;
use GhostFrog\YoutubeStudio\Model\Writing\ClipJson;
use GhostFrog\YoutubeStudio\Model\Writing\ClipList;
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
        if ($action === 'plan_clips') {
            return $this->planClips($episode, $data, $files);
        }
        if ($action === 'delete_scenes') {
            return $this->deleteScenes($episode, $data, $files);
        }
        $to = Workflow::apply($status, $action);
        // Changes typed in before pressing the button count too.
        $this->save($episode, $data, $files);
        $extra = match ($action) {
            'redo_shots' => ['feedback' => self::need($data, 'feedback', 'Say what to change.')],
            'generate' => $this->scenes($this->episodes->get($id)),
            'publish' => ['published_url' => self::videoUrl((string)($data['published_url'] ?? '')),
                'published_at' => gmdate('Y-m-d H:i:s')],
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
        if ($action === 'finish') {
            $sheet = $this->folder->sheet($id) ?? throw new InvalidArgumentException('Make the pictures and voices first.');
            if (!Mixer::current($this->episodes->get($id), $sheet)) {
                throw new InvalidArgumentException('A voice, a speed or a depth has changed since the voices were made. Press Speak it again first.');
            }
            if (!Transitions::current($this->episodes->get($id), $sheet)) {
                throw new InvalidArgumentException('A transition has changed since the pictures were put together. Press Speak it again first.');
            }
        }
        if ($action === 'finish' && Ending::shown($this->episodes->get($id)['mixer']) !== null
            && !Standing::off($renderer = $this->folder->renderer()) && !($renderer['ending'] ?? false)) {
            // An older one would leave it out without a word.
            throw new InvalidArgumentException('Your ending is saved, but the renderer needs starting again before it can add it. In its Terminal window press Ctrl and C, then run it again: ' . $this->folder->startCommand());
        }
        if ($action === 'back_to_mixer' && ($this->jobs->latest($id)['kind'] ?? '') !== JobSpec::MIX) {
            throw new InvalidArgumentException('The pictures and voices are still being made.');
        }
        if ($action === 'approve_final' && $this->episodes->get($id)['output_path'] === null) {
            throw new InvalidArgumentException('Finish the video on the Mixer tab first.');
        }
        if ($action === 'approve_final' && Workflow::spoken($episode['kind']) && !Ending::current($this->episodes->get($id)['mixer'], $this->folder->sheet($id) ?? [])) {
            throw new InvalidArgumentException('The ending has changed since the video was finished. Press Finish the video again first.');
        }
        if ($action === 'whole' && !Standing::off($renderer = $this->folder->renderer()) && !($renderer['whole'] ?? false)) {
            // An older one would refuse it, and nobody would know until the morning.
            throw new InvalidArgumentException('The renderer needs starting again before it can do this. In its Terminal window press Ctrl and C, then run it again: ' . $this->folder->startCommand());
        }
        if (in_array($action, ['approve_images', 'draft', 'rerender'], true) && Transitions::used($this->episodes->get($id)['shot_list']) !== []
            && !Standing::off($renderer = $this->folder->renderer()) && !($renderer['transitions'] ?? false)) {
            // An older one would leave them out without a word.
            throw new InvalidArgumentException('Your transitions are saved, but the renderer needs starting again before it can make them. In its Terminal window press Ctrl and C, then run it again: ' . $this->folder->startCommand());
        }
        $redraw = $action === 'redraw' ? self::chosen($data) : null;
        $stage = $action === 'redo_clips' ? $this->forgetTicked($id, $data) : $action;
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
            case 'starts':
            case 'rough':
            case 'full':
            case 'whole':
            case 'redo_clips':
                $this->jobs->clips($id, $stage);
                break;
            case 'approve_images':
            case 'draft':
            case 'rerender':
                $this->jobs->render($id);
                break;
            case 'finish':
                $this->jobs->mix($id);
                break;
            case 'review':
                $this->review($id, $data);
                break;
        }
        return [
            'approve_script' => 'Claude is breaking the script into scenes.',
            'generate' => 'The scenes are made. Give each one its picture.',
            'redo_shots' => 'Claude is planning the shots again.',
            'starts' => 'Sent to the renderer. Each one appears here as it is done.',
            'rough' => 'Sent to the renderer. Each one appears here as it is done.',
            'full' => 'Sent to the renderer. Each one appears here as it is done.',
            'whole' => 'Sent to the renderer. It goes on until every clip is at full size, so you can leave it.',
            'redo_clips' => 'Sent to the renderer. Each one appears here as it is done.',
            'redraw' => 'New pictures are on the list for the renderer.', 'approve_images' => 'Pictures approved. The video is next for the renderer.',
            'draft' => 'A draft is next for the renderer, with a card wherever a picture is missing.',
            'rerender' => 'The video is on the list to be made again.', 'finish' => 'The sound is being put together.', 'approve_final' => 'Approved. It is ready to upload.',
            'publish' => 'Marked as published.', 'reopen' => 'You can change it now. The one on YouTube stays as it is.', 'review' => 'Review saved.', 'drop' => 'Dropped.',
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
        $made = SceneJson::read((string)$episode['scene_json'], (string)$episode['script'], $episode['cast_list'], $this->config->voice(), $episode['places']);
        // Volumes of single lines go by where they are, and they are somewhere else now.
        $ending = Ending::typed((string)$made['ending']);
        return ['mixer' => ($ending === null ? [] : ['ending' => $ending]) + array_diff_key($episode['mixer'], ['lines' => 1]), 'shot_list' => $made['shots'], 'cast_list' => $made['cast'], 'places' => $made['places'], 'clip_list' => [], 'clip_json' => null, 'error' => null] + array_filter(['style_words' => $made['style'], 'portrait' => $made['portrait']]);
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
        // Its clips go too, or they would turn up in a new scene that gets the same number.
        $clips = $this->episodes->get($id)['clip_list'];
        $this->episodes->forgetClips($id, array_column($clips[$shotId] ?? [], 'id'));
        $this->episodes->change($id, ['shot_list' => $shots, 'clip_list' => array_diff_key($clips, [$shotId => 1])]);
        $heir === null ? $this->episodes->forgetPictures($id, $shotId) : $this->episodes->handOver($id, $shotId, $heir);
        return 'Scene deleted.';
    }

    /** The clips in what was pasted from Claude. What was made for those that are the same as before is kept. */
    private function planClips(array $episode, array $data, array $files): string
    {
        $id = (int)$episode['episode_id'];
        if ($episode['status'] !== Workflow::IMAGES) {
            throw new InvalidArgumentException('That is not possible now: the episode has moved on. Refresh the page.');
        }
        $this->save($episode, $data, $files);
        $episode = $this->episodes->get($id);
        $list = ClipJson::read((string)$episode['clip_json'], $episode, $this->episodes->pictures($id));
        [$all, $moving] = ClipList::changed($episode['clip_list'], $list);
        $this->episodes->change($id, ['clip_list' => $list]);
        $this->episodes->forgetClips($id, $all);
        $this->episodes->forgetClips($id, $moving, [ClipList::KEPT_AS[ClipList::ROUGH], ClipList::KEPT_AS[ClipList::FULL]]);
        return count(array_merge(...array_values($list))) . ' clips planned.';
    }

    /** Forgets what is ticked, so that it is made again. New starting pictures come first, as you will want to see those. */
    private function forgetTicked(int $id, array $data): string
    {
        $ticked = static fn(string $field): array => array_values(array_filter(array_map('strval', (array)($data[$field] ?? []))));
        [$starts, $clips] = [$ticked('redo_start'), $ticked('redo_clip')];
        if ($starts === [] && $clips === []) {
            throw new InvalidArgumentException('Tick the ones to do again first.');
        }
        $this->episodes->forgetClips($id, $starts);
        $this->episodes->forgetClips($id, $clips, [ClipList::KEPT_AS[ClipList::ROUGH], ClipList::KEPT_AS[ClipList::FULL]]);
        return $starts !== [] ? ClipList::STARTS : ClipList::ROUGH;
    }

    /** What was typed about the clips, and pictures or clips of your own for them. */
    private function saveClips(array $episode, array $data, array $files): void
    {
        $id = (int)$episode['episode_id'];
        $list = $episode['clip_list'];
        foreach ($list as $shotId => $clips) {
            foreach ($clips as $i => $clip) {
                foreach (['happens', 'picture'] as $field) {
                    $typed = trim((string)($data['clip'][$clip['id']][$field] ?? ''));
                    // Emptied by mistake, it stays as it was: without it nothing can be made.
                    $list[$shotId][$i][$field] = $typed === '' ? $clip[$field] : mb_substr($typed, 0, 1500);
                }
                if (($files[$clip['id']]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $path = $this->folder->upload($id, $clip['id'], $files[$clip['id']]);
                    $kind = str_ends_with($path, '.mp4') ? ClipList::FULL : ClipList::STARTS;
                    if ($kind === ClipList::STARTS) {
                        $this->episodes->forgetClips($id, [$clip['id']]);
                    }
                    $this->episodes->addPicture($id, $clip['id'], $path, null, ClipList::KEPT_AS[$kind]);
                }
            }
        }
        $change = ($list === $episode['clip_list'] ? [] : ['clip_list' => $list])
            + (isset($data['clip_json']) ? ['clip_json' => mb_substr(trim((string)$data['clip_json']), 0, 500000) ?: null] : []);
        if ($change !== []) {
            $this->episodes->change($id, $change);
        }
    }

    /** Every scene, with the pictures and the 3D made for them, so that nothing of them turns up in new ones. */
    private function deleteScenes(array $episode, array $data, array $files): string
    {
        $id = (int)$episode['episode_id'];
        if ($episode['status'] !== Workflow::IMAGES) {
            throw new InvalidArgumentException('That is not possible now: the episode has moved on. Refresh the page.');
        }
        $this->save($episode, $data, $files);
        $this->episodes->change($id, ['shot_list' => [], 'clip_list' => [], 'clip_json' => null]);
        $this->episodes->clearPictures($id);
        $this->films->forget($id);
        return 'All the scenes are deleted.';
    }

    private function save(array $episode, array $data, array $files): string
    {
        $id = (int)$episode['episode_id'];
        if (is_array($data['about'] ?? null)) {
            $this->episodes->changeAbout($id, $data['about'], $episode['status'] === Workflow::SCRIPT);
        }
        if (in_array($episode['status'], Workflow::SCRIPTING, true)) {
            $this->saveScript($episode, $data);
            $this->saveAssets($this->episodes->get($id), $data, $files);
            $this->saveSound($this->episodes->get($id), $data);
        }
        if (is_array($data['transition'] ?? null) && in_array($episode['status'], [Workflow::IMAGES, Workflow::FINAL], true)) {
            $shots = Transitions::choose($episode['shot_list'], $data['transition']);
            if ($shots !== $episode['shot_list']) {
                $this->episodes->change($id, ['shot_list' => $shots]);
                $episode['shot_list'] = $shots;
            }
        }
        switch ($episode['status']) {
            case Workflow::IMAGES:
                $this->savePictures($episode, $data, $files);
                $this->saveClips($episode, $data, $files);
                if (isset($data['film_json'])) {
                    $this->films->keep($id, (string)$data['film_json']);
                }
                break;
            case Workflow::READY:
                $this->saveUpload($episode, $data);
                break;
        }
        return 'Saved.';
    }

    /** What goes on YouTube with the video. */
    private function saveUpload(array $episode, array $data): void
    {
        if (!is_array($data['upload'] ?? null)) {
            return;
        }
        $title = UploadPack::clean((string)($data['upload']['title'] ?? ''), UploadPack::TITLE_LIMIT);
        $notes = UploadPack::typed($episode, $data['upload'], $this->config->descriptionFooter());
        // The Topic tab has the same title in it. Whichever was changed is the one meant.
        $change = ($title === '' || $title === UploadPack::clean((string)$episode['working_title'], UploadPack::TITLE_LIMIT) ? [] : ['working_title' => $title])
            + ($notes == $episode['script_notes'] ? [] : ['script_notes' => $notes]);
        if ($change !== []) {
            $this->episodes->change((int)$episode['episode_id'], $change);
        }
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

    /** What people and places look like, their pictures, and a place that was added. */
    private function saveAssets(array $episode, array $data, array $files): void
    {
        $id = (int)$episode['episode_id'];
        $typed = static fn(string $key): string => trim((string)($data['asset'][$key] ?? ''));
        $cast = array_map(static function (array $person) use ($typed, $data): array {
            $key = Assets::key(Assets::PERSON, $person['name']);
            $pose = mb_substr(trim((string)($data['pose'][$key] ?? $person['pose'] ?? '')), 0, 500);
            return ['look' => mb_substr($typed($key), 0, 500) ?: $person['look']] + array_diff_key($person, ['pose' => 1]) + ($pose === '' ? [] : ['pose' => $pose]);
        }, $episode['cast_list']);
        // A place without a description is taken out.
        $places = array_values(array_filter(array_map(static fn(array $place): array => ['name' => $place['name'],
            'look' => isset($data['asset'][Assets::key(Assets::PLACE, $place['name'])]) ? $typed(Assets::key(Assets::PLACE, $place['name'])) : $place['look']], $episode['places']),
            static fn(array $place): bool => $place['look'] !== '' || !isset($data['asset'][Assets::key(Assets::PLACE, $place['name'])])));
        $new = (array)($data['new_place'] ?? []);
        if (trim((string)($new['name'] ?? '')) !== '') {
            $places = Assets::places($places, [$new]);
        }
        $change = array_filter(['cast_list' => $cast, 'places' => $places], static fn(array $list, string $field): bool => $list != $episode[$field], ARRAY_FILTER_USE_BOTH)
            + (isset($data['asset'][Assets::STYLE]) && $typed(Assets::STYLE) !== (string)$episode['style_words'] ? ['style_words' => mb_substr($typed(Assets::STYLE), 0, 1000) ?: null] : []);
        $usual = JobSpec::usualSettings((string)$episode['format']);
        if (isset($data['portrait'])) {
            $portrait = mb_substr(trim((string)$data['portrait']), 0, 1000);
            $change['portrait'] = $portrait === '' ? null : $portrait;
        }
        foreach (['picture' => 'picture_settings', 'clip' => 'clip_settings'] as $which => $field) {
            if (isset($data['settings'][$which])) {
                $settings = mb_substr(trim((string)$data['settings'][$which]), 0, 255);
                // Left as the usual ones, they follow the shape of the video.
                $change[$field] = $settings === $usual[$which] ? null : $settings;
            }
        }
        if ($change !== []) {
            $this->episodes->change($id, $change);
        }
        foreach (Assets::all($change + $episode, []) as $asset) {
            if (($files[$asset['key']]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $this->episodes->addPicture($id, $asset['key'], $this->folder->upload($id, $asset['key'], $files[$asset['key']]), null, Episodes::UPLOAD);
            }
        }
    }

    private function savePictures(array $episode, array $data, array $files): void
    {
        $id = (int)$episode['episode_id'];
        $shots = $episode['shot_list'];
        foreach ($shots as $i => $shot) {
            $typed = (array)($data['shot'][$shot['id']] ?? []);
            foreach (['screen_text', 'image_prompt', 'moves', 'place'] as $field) {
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
        if (in_array($episode['status'], [Workflow::DRAWING, Workflow::RENDERING], true)) {
            $this->jobs->again($id);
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

    /** The music, how everybody sounds, lines turned up or down, and the words after the story. */
    private function saveSound(array $episode, array $data): void
    {
        $change = isset($data['music']) ? ['music' => $this->music($data), 'music_start' => min(3600, max(0, (int)($data['music_start'] ?? 0)))] : [];
        if (is_array($data['mix'] ?? null)) {
            $change += ['mixer' => Mixer::settings($data['mix'] + $episode['mixer'], $this->config->musicVolume()) + array_intersect_key($episode['mixer'], ['ending' => 1]), 'cast_list' => Mixer::cast($episode['cast_list'], (array)($data['mix']['cast'] ?? []))];
        }
        if (is_array($data['ending'] ?? null)) {
            $ending = Ending::typed((string)($data['ending']['text'] ?? ''), $data['ending']['seconds'] ?? null);
            $change['mixer'] = ($ending === null ? [] : ['ending' => $ending]) + array_diff_key($change['mixer'] ?? $episode['mixer'], ['ending' => 1]);
        }
        if ($change !== []) {
            $this->episodes->change((int)$episode['episode_id'], $change);
        }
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
