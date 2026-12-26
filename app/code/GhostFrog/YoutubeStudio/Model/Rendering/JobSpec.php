<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Rendering;

use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\Workflow;
use GhostFrog\YoutubeStudio\Model\Writing\ShotList;

/** Writes out what the renderer needs to know, so it never has to ask Magento anything. */
class JobSpec
{
    public const IMAGES = 'images';
    public const RENDER = 'render';
    public const ANIMATE = 'animate';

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
     * Still pictures to turn into moving clips.
     *
     * @param array<string, list<array>> $pictures Shot ID => its pictures.
     * @param string[] $only Shot IDs.
     */
    public function animate(array $episode, array $pictures, array $only): array
    {
        $shots = [];
        foreach ($episode['shot_list'] as $i => $shot) {
            $still = in_array($shot['id'], $only, true) && ShotList::needsImage($shot) ? ShotList::still($shot, $pictures) : null;
            if ($still !== null) {
                $shots[] = ['id' => $shot['id'], 'image' => substr($still['path'], strlen(Folder::ROOT) + 1),
                    'prompt' => $this->movement($shot, $episode), 'seconds' => ShotList::seconds($episode['shot_list'], $i) + 0.4];
            }
        }
        return $this->head($episode, self::ANIMATE) + ['shots' => $shots];
    }

    /** The model is told what is there as well as what moves, or it makes things up. */
    private function movement(array $shot, array $episode): string
    {
        return implode('. ', array_filter([rtrim(($shot['moves'] ?? '') ?: 'Small natural movements, breathing and blinking, while the camera drifts very slowly', '. '),
            rtrim($shot['image_prompt'], '. '), $this->style($episode), 'Real, natural movement at normal speed, one continuous take. Nobody speaks']));
    }

    /** @param array<string, list<array>> $pictures Shot ID => its pictures. */
    public function render(array $episode, array $pictures): array
    {
        $shots = [];
        foreach ($episode['shot_list'] as $shot) {
            $picked = ShotList::picked($shot, $pictures);
            $file = $picked === null ? null : substr($picked['path'], strlen(Folder::ROOT) + 1);
            $moving = $file !== null && str_ends_with($file, '.mp4');
            $source = $shot['source'] === null ? null : ($episode['sources'][$shot['source']] ?? null);
            $shots[] = [
                'id' => $shot['id'], 'type' => $shot['type'], 'narration' => $shot['narration'],
                'screen_text' => $shot['screen_text'], 'image_prompt' => $shot['image_prompt'], 'motion' => $shot['motion'],
                'focus' => [$shot['focus_x'], $shot['focus_y']], 'items' => $shot['items'], 'unit' => $shot['unit'],
                'layout' => $shot['layout'], 'links' => $shot['links'], 'character' => $shot['character'],
                'people' => $shot['people'] ?? [], 'setting' => $shot['setting'] ?? 'plain',
                'image' => $moving ? null : $file, 'clip' => $moving ? $file : null,
                'voice' => $shot['voice'] ?? null, 'take' => $shot['take'] ?? null, 'joined' => $shot['joined'] ?? false, 'seconds' => $shot['seconds'] ?? 0,
                'source' => $source === null ? null : ['title' => $source['title'], 'url' => $source['url']],
            ];
        }
        return $this->head($episode, self::RENDER) + [
            'splash' => $this->config->splash(),
            // A story cuts hard from picture to picture and has no closing card.
            'cuts' => Workflow::spoken($episode['kind']), 'end' => !Workflow::spoken($episode['kind']),
            'look' => $episode['look'], 'title' => $episode['working_title'], 'channel' => $this->config->channelName(),
            'voice' => $this->config->voice(), 'speed' => $this->config->speed(),
            'captions' => $this->config->burnCaptions($episode['format']), 'caption_style' => $this->config->captionStyle(),
            'music' => $episode['music'] === null ? null : 'music/' . $episode['music'], 'music_volume' => $this->config->musicVolume(),
            'shots' => $shots,
        ];
    }

    /** The style comes first, or a colour named in the scene wins over a style that has none. */
    private function prompt(array $shot, array $episode): string
    {
        return implode('. ', array_filter([$this->style($episode), 'The scene: ' . rtrim($shot['image_prompt'], '. '), $this->people($shot, $episode)]));
    }

    /** The same for pasting into Midjourney, which wants the subject first and the shape at the end. */
    public function midjourney(array $shot, array $episode): string
    {
        return preg_replace('/\s+/u', ' ', implode('. ', array_filter([rtrim($shot['image_prompt'], '. '), $this->people($shot, $episode),
            $this->style($episode)]))) . ($episode['format'] === Workflow::SHORT ? ' --ar 9:16' : ' --ar 16:9');
    }

    private function style(array $episode): string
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
        return implode('. ', $looks) ?: ($shot['character'] ? rtrim($this->config->character(), '. ') : '');
    }

    private function head(array $episode, string $kind): array
    {
        return ['version' => 1, 'kind' => $kind, 'episode_id' => (int)$episode['episode_id'],
            'folder' => 'episodes/' . (int)$episode['episode_id'], 'format' => $episode['format']];
    }
}
