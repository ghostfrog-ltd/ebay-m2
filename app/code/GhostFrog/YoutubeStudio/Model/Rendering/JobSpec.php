<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Rendering;

use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\Workflow;
use GhostFrog\YoutubeStudio\Model\Writing\Assets;
use GhostFrog\YoutubeStudio\Model\Writing\ClipList;
use GhostFrog\YoutubeStudio\Model\Writing\ShotList;

/** Writes out what the renderer needs to know, so it never has to ask Magento anything. */
class JobSpec
{
    public const IMAGES = 'images';
    public const RENDER = 'render';
    public const MIX = 'mix';
    public const POSE = 'Looking straight at the camera, showing off the oddest thing about them';

    public function __construct(private readonly Config $config, private readonly Styles $styles)
    {
    }

    /** @param string[]|null $only Shot IDs to draw, or null for every shot that has a picture. */
    public function images(array $episode, ?array $only): array
    {
        $shots = [];
        foreach ($episode['shot_list'] as $shot) {
            if (ShotList::needsImage($shot) && ($shot['same_as'] ?? null) === null && ($only === null || in_array($shot['id'], $only, true))) {
                $shots[] = ['id' => $shot['id'], 'prompt' => $this->prompt($shot, $episode)];
            }
        }
        $upright = $episode['format'] === Workflow::SHORT;
        return $this->head($episode, self::IMAGES) + ['look' => $episode['look'],
            // Quick cuts need many pictures at minutes each, so one to start with; any can be drawn again.
            'count' => Workflow::spoken($episode['kind']) ? 1 : $this->config->imagesPerShot(), 'steps' => $this->config->imageSteps(),
            'width' => $upright ? 768 : 1344, 'height' => $upright ? 1344 : 768, 'shots' => $shots,
        ];
    }

    /**
     * One stage of the clips, for those that have not got there yet.
     *
     * @param array<string, list<array>> $pictures Shot or clip ID => what was made for it.
     */
    public function clips(array $episode, array $pictures, string $stage): array
    {
        $scenes = array_column(ClipList::scenes($episode['shot_list']), 'shot', 'id');
        $clips = [];
        foreach (ClipList::left(ClipList::all($episode, $pictures), $stage) as $clip) {
            $made = $clip['made'];
            $starts = $stage === ClipList::STARTS || $stage === ClipList::WHOLE && $clip['start'] === null && $made === null;
            $from = $starts ? ShotList::still($scenes[substr($clip['id'], 0, -1)], $pictures) : $clip['start'];
            if ($from === null) {
                continue;
            }
            $clips[] = ['id' => $clip['id'], 'image' => self::file($from), 'seconds' => min(ClipList::LONGEST, $clip['seconds'] + .4)] + match ($stage) {
                ClipList::WHOLE => $this->whole($clip, $episode),
                ClipList::STARTS => ['prompt' => $this->start($clip, $episode)],
                ClipList::ROUGH => ['prompt' => $this->movement($clip, $episode)],
                // The very same clip, with the words it was begun with, even if they have been changed since.
                ClipList::FULL => self::begun($made),
            };
        }
        return $this->head($episode, $stage) + ['clips' => $clips];
    }

    /** A clip's stages, one after another. Without a starting picture, the image is the example to draw one from. */
    private function whole(array $clip, array $episode): array
    {
        $stages = ClipList::ahead($clip);
        return ['stages' => $stages] + ($stages === [ClipList::FULL] ? self::begun($clip['made']) : ['prompt' => $this->movement($clip, $episode)])
            + (in_array(ClipList::STARTS, $stages, true) ? ['start_prompt' => $this->start($clip, $episode)] : []);
    }

    private static function begun(array $made): array
    {
        return ['prompt' => (string)$made['prompt'], 'rough' => self::file($made), 'seed' => ClipList::seed($made['path'])];
    }

    private static function file(array $made): string
    {
        return substr($made['path'], strlen(Folder::ROOT) + 1);
    }

    /** The scene's picture is the example, so that people and places stay as they are in it. */
    private function start(array $clip, array $episode): string
    {
        return implode('. ', array_filter(['A completely new camera angle on the place in the reference image, on the same day and in the same light',
            'Exactly the same drawing style, colours, line work and character designs as the reference image', rtrim($clip['picture'], '. '),
            $this->people($clip, $episode), $this->style($episode), 'No writing']));
    }

    private function movement(array $clip, array $episode): string
    {
        return implode('. ', array_filter([rtrim($clip['happens'], '. '), $this->people($clip, $episode), $this->style($episode),
            $this->config->prompt('footage_prompt', $episode)]));
    }

    /** @param array<string, list<array>> $pictures Shot ID => its pictures. */
    public function render(array $episode, array $pictures): array
    {
        $shots = [];
        $all = ClipList::all($episode, $pictures);
        $said = Mixer::spoken($episode);
        $names = array_combine(array_map(mb_strtolower(...), array_keys($said)), array_keys($said));
        foreach ($episode['shot_list'] as $shot) {
            $picked = ShotList::picked($shot, $pictures);
            $file = $picked === null ? null : self::file($picked);
            $clips = array_map(static fn(array $clip): array => ['file' => substr($clip['file'], strlen(Folder::ROOT) + 1)] + $clip, ClipList::finished($all, $shot['id']));
            $moving = $file !== null && str_ends_with($file, '.mp4');
            $who = $names[mb_strtolower((string)($shot['who'] ?? ''))] ?? (string)($shot['who'] ?? '');
            $source = $shot['source'] === null ? null : ($episode['sources'][$shot['source']] ?? null);
            $shots[] = [
                'id' => $shot['id'], 'type' => $shot['type'], 'narration' => $shot['narration'],
                'screen_text' => $shot['screen_text'], 'image_prompt' => $shot['image_prompt'], 'motion' => Workflow::spoken($episode['kind']) ? 'still' : $shot['motion'],
                'focus' => [$shot['focus_x'], $shot['focus_y']], 'items' => $shot['items'], 'unit' => $shot['unit'],
                'layout' => $shot['layout'], 'links' => $shot['links'], 'character' => $shot['character'],
                'people' => $shot['people'] ?? [], 'setting' => $shot['setting'] ?? 'plain',
                'image' => $moving ? null : $file, 'clips' => $clips ?: ($moving ? [['file' => $file, 'seconds' => 1]] : []),
                // Whoever speaks sounds as they are set now, not as they were when the scenes were made.
                'voice' => ($shot['voice'] ?? null) === null ? null : ($said[$who]['voice'] ?? $shot['voice']), 'who' => $who,
                'speed' => ($said[$who]['speed'] ?? 100) / 100, 'depth' => ($said[$who]['depth'] ?? 100) / 100, 'take' => $shot['take'] ?? null, 'joined' => $shot['joined'] ?? false, 'seconds' => $shot['seconds'] ?? 0,
                'transition' => Transitions::of($shot),
                'source' => $source === null ? null : ['title' => $source['title'], 'url' => $source['url']],
            ];
        }
        return $this->head($episode, self::RENDER) + [
            'splash' => $this->config->splash(),
            // A story cuts hard from picture to picture and has no closing card.
            'cuts' => Workflow::spoken($episode['kind']), 'end' => !Workflow::spoken($episode['kind']),
            // It fades out after its last line instead, and stays black for this many seconds.
            'black' => Workflow::spoken($episode['kind']) ? 2 : 0,
            // Its picture and its voices are made apart, for the Mixer tab.
            'mixer' => Workflow::spoken($episode['kind']), 'said_by' => (object)$said,
            // Kept with the picture, to tell when it no longer has the ones chosen.
            'transitions' => (object)Transitions::used($episode['shot_list']),
            'look' => $episode['look'], 'title' => $episode['working_title'], 'channel' => $this->config->channelName(),
            'voice' => $this->config->voice(), 'speed' => $this->config->speed(),
            'captions' => $this->config->burnCaptions($episode['format']), 'caption_style' => $this->config->captionStyle(),
            'music' => $episode['music'] === null ? null : 'music/' . $episode['music'], 'music_volume' => $this->config->musicVolume(),
            'music_start' => (int)($episode['music_start'] ?? 0),
            'shots' => $shots,
        ];
    }

    /** The sound, for the picture and the voices there are. */
    public function mix(array $episode): array
    {
        $set = Mixer::settings($episode['mixer'], $this->config->musicVolume());
        $people = [];
        foreach (Mixer::speakers($episode) as $person) {
            $sound = Mixer::person($person);
            $people[$person['name']] = ['volume' => $sound['volume'] / 100, 'echo' => $sound['echo'] / 100];
        }
        return $this->head($episode, self::MIX) + [
            'music' => $episode['music'] === null ? null : 'music/' . $episode['music'], 'music_volume' => $set['music_volume'] / 100,
            'music_start' => (int)$episode['music_start'], 'duck' => $set['duck'] / 100, 'people' => (object)$people,
            'lines' => (object)array_map(static fn(int $volume): float => $volume / 100, $set['lines']),
            'ending' => Ending::shown($episode['mixer']),
        ];
    }

    /** The style comes first, or a colour named in the scene wins over a style that has none. */
    private function prompt(array $shot, array $episode): string
    {
        return implode('. ', array_filter([$this->style($episode), 'The scene: ' . rtrim($shot['image_prompt'], '. '), $this->people($shot, $episode)]));
    }

    /** The same for pasting into Midjourney. What comes first counts the most, so that is the style. */
    public function midjourney(array $shot, array $episode): string
    {
        return self::forMidjourney([$this->style($episode), rtrim($shot['image_prompt'], '. '), $this->people($shot, $episode)], self::settings($episode)['picture']);
    }

    /** A clip's starting picture, for making it in Midjourney. */
    public function clipForMidjourney(array $clip, array $episode): string
    {
        return $this->midjourney(['image_prompt' => $clip['picture']] + $clip, $episode);
    }

    /** One person or place alone, for every other picture to be made from. */
    public function assetForMidjourney(array $asset, array $episode): string
    {
        $style = $this->style($episode);
        if ($asset['kind'] === Assets::PLACE) {
            // Words about people would put some in it.
            $style = implode(', ', preg_grep('/\b(?:characters?|faces?|people|person|bod(?:y|ies))\b/i', array_map('trim', explode(',', $style)), PREG_GREP_INVERT));
        }
        return self::forMidjourney([$style, ucfirst(rtrim($asset['look'], '. ')),
            ...($asset['kind'] === Assets::PLACE ? ['The whole place, with nobody in it'] : [ucfirst(rtrim(($asset['pose'] ?? '') ?: self::POSE, '. ')), ucfirst(rtrim(self::portrait($episode), '. '))])], self::settings($episode)['picture']);
    }

    /** What happens in a clip, for animating its picture. The style is in the picture already. */
    public function movementForMidjourney(array $clip, array $episode): string
    {
        return self::forMidjourney([rtrim($clip['happens'], '. ')], self::settings($episode)['clip']);
    }

    /** What is behind the characters in the pictures of their own, and the light. It never goes into a scene. */
    public static function portrait(array $episode): string
    {
        return (string)($episode['portrait'] ?? '');
    }

    /** What goes on the end of a prompt for Midjourney. @return array{picture: string, clip: string} */
    public static function settings(array $episode): array
    {
        $usual = self::usualSettings((string)$episode['format']);
        return ['picture' => $episode['picture_settings'] ?? $usual['picture'], 'clip' => $episode['clip_settings'] ?? $usual['clip']];
    }

    /** The shape, and one clip at a time, as four cost four times as much. @return array{picture: string, clip: string} */
    public static function usualSettings(string $format): array
    {
        return ['picture' => $format === Workflow::SHORT ? '--ar 9:16' : '--ar 16:9', 'clip' => '--bs 1'];
    }

    private static function forMidjourney(array $words, string $settings): string
    {
        return trim(preg_replace('/\s+/u', ' ', implode('. ', array_filter($words)) . ' ' . $settings));
    }

    public function style(array $episode): string
    {
        return rtrim(trim((string)$episode['style_words']) ?: $this->styles->get((string)$episode['look'])['prompt'], '. ');
    }

    /** How the people in a shot look, in the same words every time so they come out alike. */
    private function people(array $shot, array $episode): string
    {
        $looks = [];
        foreach ($episode['cast_list'] as $person) {
            if ($person['look'] !== '' && in_array($person['name'], $shot['shows'] ?? [], true)) {
                $looks[] = $person['name'] . ' is ' . lcfirst(rtrim($person['look'], '. '));
            }
        }
        return implode('. ', $looks) ?: (($shot['character'] ?? false) ? rtrim($this->config->character(), '. ') : '');
    }

    private function head(array $episode, string $kind): array
    {
        return ['version' => 1, 'kind' => $kind, 'episode_id' => (int)$episode['episode_id'],
            'folder' => 'episodes/' . (int)$episode['episode_id'], 'format' => $episode['format']];
    }
}
