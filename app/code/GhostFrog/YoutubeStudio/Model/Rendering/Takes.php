<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Rendering;

use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Writing\Assets;
use GhostFrog\YoutubeStudio\Model\Writing\Lines;
use InvalidArgumentException;

/** Somebody's lines in another voice, to hear in the video on the Mixer tab before it is spoken again. Nothing is kept with the episode. */
class Takes
{
    public function __construct(private readonly Episodes $episodes, private readonly Folder $folder, private readonly Config $config)
    {
    }

    /** @return array{url?: string, lines?: array, says?: string, wait?: bool} The recording, or what to say while there is none. */
    public function get(int $episodeId, string $key, array $typed): array
    {
        $sheet = $this->folder->sheet($episodeId);
        $person = current(array_filter(Mixer::speakers($this->episodes->get($episodeId)),
            static fn(array $person): bool => Assets::key(Assets::PERSON, $person['name']) === $key));
        $voice = (string)($typed['voice'] ?? '');
        if ($sheet === null || !$person || !isset(Lines::VOICES[$voice])) {
            throw new InvalidArgumentException('Refresh the page and try again.');
        }
        $sound = Mixer::person($typed);
        $ask = ['folder' => "episodes/$episodeId", 'voice' => $voice, 'speed' => $sound['speed'] / 100, 'depth' => $sound['depth'] / 100, 'pace' => $this->config->speed(),
            'lines' => array_values(array_map(static fn(array $line): array => ['id' => $line['id'], 'text' => $line['text']],
                array_filter($sheet['lines'], static fn(array $line): bool => $line['who'] === $person['name'])))];
        $name = substr(md5(json_encode($ask, JSON_THROW_ON_ERROR)), 0, 12);
        $made = $this->folder->take($episodeId, $name);
        if ($made !== null) {
            return $made;
        }
        $renderer = $this->folder->renderer();
        if (Standing::off($renderer)) {
            return ['says' => 'The renderer is off, so you hear the old voice. Start it and press Play again.'];
        }
        if (!($renderer['asks'] ?? false)) {
            return ['says' => 'The renderer has to be started again before it can do this, so you hear the old voice. In its window press Ctrl+C, then run the same command again.'];
        }
        $this->folder->ask("$episodeId-$key", $ask + ['name' => $name]);
        return ['wait' => true, 'says' => $this->folder->busy() ? 'The renderer is busy with something else. The new voice comes after that.' : "Recording {$person['name']} in the new voice..."];
    }
}
