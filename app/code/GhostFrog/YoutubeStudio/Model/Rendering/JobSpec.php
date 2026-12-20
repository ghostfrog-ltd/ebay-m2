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

    public function __construct(private readonly Config $config, private readonly Styles $styles)
    {
    }

    /** @param string[]|null $only Shot IDs to draw, or null for every shot that has a picture. */
    public function images(array $episode, ?array $only): array
    {
        $style = $this->styles->get((string)$episode['look']);
        $shots = [];
        foreach ($episode['shot_list'] as $shot) {
            if (ShotList::needsImage($shot) && ($only === null || in_array($shot['id'], $only, true))) {
                $shots[] = ['id' => $shot['id'], 'prompt' => $this->prompt($shot, $style['prompt'])];
            }
        }
        $upright = $episode['format'] === Workflow::SHORT;
        return $this->head($episode, self::IMAGES) + ['look' => $episode['look'],
            'count' => $this->config->imagesPerShot(), 'steps' => $this->config->imageSteps(),
            'width' => $upright ? 768 : 1344, 'height' => $upright ? 1344 : 768, 'shots' => $shots,
        ];
    }

    /** @param array<string, list<array>> $pictures Shot ID => its pictures. */
    public function render(array $episode, array $pictures): array
    {
        $shots = [];
        foreach ($episode['shot_list'] as $shot) {
            $picked = array_values(array_filter($pictures[$shot['id']] ?? [], static fn(array $p): bool => (bool)$p['picked']));
            $source = $shot['source'] === null ? null : ($episode['sources'][$shot['source']] ?? null);
            $shots[] = [
                'id' => $shot['id'], 'type' => $shot['type'], 'narration' => $shot['narration'],
                'screen_text' => $shot['screen_text'], 'image_prompt' => $shot['image_prompt'], 'motion' => $shot['motion'],
                'focus' => [$shot['focus_x'], $shot['focus_y']], 'items' => $shot['items'], 'unit' => $shot['unit'],
                'layout' => $shot['layout'], 'links' => $shot['links'], 'character' => $shot['character'],
                'people' => $shot['people'] ?? [], 'setting' => $shot['setting'] ?? 'plain',
                'image' => $picked === [] ? null : substr($picked[0]['path'], strlen(Folder::ROOT) + 1),
                'source' => $source === null ? null : ['title' => $source['title'], 'url' => $source['url']],
            ];
        }
        return $this->head($episode, self::RENDER) + [
            'look' => $episode['look'], 'title' => $episode['working_title'], 'channel' => $this->config->channelName(),
            'voice' => $this->config->voice(), 'speed' => $this->config->speed(),
            'captions' => $this->config->burnCaptions($episode['format']),
            'music' => $episode['music'] === null ? null : 'music/' . $episode['music'], 'music_volume' => $this->config->musicVolume(),
            'shots' => $shots,
        ];
    }

    /** The style comes first, or a colour named in the scene wins over a style that has none. */
    private function prompt(array $shot, string $style): string
    {
        return implode('. ', array_filter([$style, 'The scene: ' . rtrim($shot['image_prompt'], '. '),
            $shot['character'] ? rtrim($this->config->character(), '. ') : '']));
    }

    private function head(array $episode, string $kind): array
    {
        return ['version' => 1, 'kind' => $kind, 'episode_id' => (int)$episode['episode_id'],
            'folder' => 'episodes/' . (int)$episode['episode_id'], 'format' => $episode['format']];
    }
}
