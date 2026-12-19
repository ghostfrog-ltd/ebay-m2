<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/** Settings under GhostFrog → YouTube → Studio Configuration. */
class Config
{
    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function words(string $format): int
    {
        return max(30, (int)$this->text($format === Workflow::SHORT ? 'script/words_short' : 'script/words_long'));
    }

    public function searches(): int
    {
        return min(30, max(0, (int)$this->text('script/searches')));
    }

    public function voiceNotes(): string
    {
        return $this->text('script/voice_notes');
    }

    public function character(): string
    {
        return $this->text('images/character');
    }

    public function imageStyle(): string
    {
        return $this->text('images/style');
    }

    public function imageNegative(): string
    {
        return $this->text('images/negative');
    }

    public function imagesPerShot(): int
    {
        return min(8, max(1, (int)$this->text('images/per_shot')));
    }

    /** 0 leaves it to Draw Things. */
    public function imageSteps(): int
    {
        return min(150, max(0, (int)$this->text('images/steps')));
    }

    public function channelName(): string
    {
        return $this->text('video/channel_name');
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
