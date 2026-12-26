<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use GhostFrog\YoutubeStudio\Model\Writing\Plain;
use Magento\Framework\App\Config\ScopeConfigInterface;

/** Settings under GhostFrog → YouTube → Studio Configuration. */
class Config
{
    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    /** How many words to aim for. A narrator says about 2.3 a second; characters leave more gaps. */
    public function words(array $episode): int
    {
        if ((int)($episode['seconds'] ?? 0) > 0) {
            return (int)round($episode['seconds'] * (Workflow::spoken($episode['kind']) ? 2.0 : 2.3));
        }
        $format = $episode['format'];
        return max(30, (int)$this->text($format === Workflow::SHORT ? 'script/words_short' : 'script/words_long'));
    }

    public function searches(): int
    {
        return min(30, max(0, (int)$this->text('script/searches')));
    }

    /** The instructions Claude and the Mac work to. An episode can have its own version of each. */
    public const PROMPTS = ['writer_prompt' => 'Script writer', 'editor_prompt' => 'Script editor', 'shots_prompt' => 'Scene writer',
        'film_prompt' => '3D scene', 'clip_prompt' => 'Clip planner', 'footage_prompt' => 'Video'];

    /** What every video is made with. */
    public function usualPrompt(string $which): string
    {
        return isset(self::PROMPTS[$which]) ? $this->text('script/' . $which) : '';
    }

    /** What this video is made with: its own, or the usual one. */
    public function prompt(string $which, array $episode): string
    {
        return Plain::text($episode[$which] ?? null) ?: $this->usualPrompt($which);
    }

    public function examples(): string
    {
        return $this->text('script/examples');
    }

    public function voiceNotes(): string
    {
        return $this->text('script/voice_notes');
    }

    public function character(): string
    {
        return $this->text('images/character');
    }

    public function imagesPerShot(): int
    {
        return min(8, max(1, (int)$this->text('images/per_shot')));
    }

    /** 0 uses what suits the model. */
    public function imageSteps(): int
    {
        return min(150, max(0, (int)$this->text('images/steps')));
    }

    public function channelName(): string
    {
        return $this->text('video/channel_name');
    }

    /** The splash screen: where it goes (start, hook or none), the name on it and a small line under that. */
    public function splash(): array
    {
        return ['where' => $this->text('video/splash') ?: 'start', 'name' => $this->channelName(), 'small' => $this->text('video/splash_small')];
    }

    public function voice(): string
    {
        return $this->text('video/voice') ?: 'bm_george';
    }

    public function speed(): float
    {
        return min(1.5, max(0.7, (float)$this->text('video/speed') ?: 1.0));
    }

    public function burnCaptions(string $format): bool
    {
        $where = $this->text('video/captions');
        return $where === 'both' || ($where === 'short' && $format === Workflow::SHORT);
    }

    public function captionStyle(): string
    {
        return $this->text('video/caption_style') ?: 'yellow';
    }

    public function musicVolume(): float
    {
        return min(100, max(0, (int)$this->text('video/music_volume'))) / 100;
    }

    public function descriptionFooter(): string
    {
        return $this->text('video/description_footer');
    }

    private function text(string $path): string
    {
        return trim((string)$this->config->getValue('ghostfrog_youtubestudio/' . $path));
    }
}
