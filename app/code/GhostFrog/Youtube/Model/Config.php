<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

/** Settings under GhostFrog → YouTube → Configuration. */
class Config
{
    private const PREFIX = 'ghostfrog_youtube/';
    /** Shadow's key, used when YouTube has none of its own. Same Console organisation, same monthly credit. */
    private const SHADOW_KEY = 'ghostfrog_ebayshadow/claude/api_key';

    /** Days YouTube lets us keep statistics without and with its analytics amendment: 30, less a day as the clean-up is daily, and 36 months. */
    private const KEEP_WITHOUT_AMENDMENT = 29;
    private const KEEP_WITH_AMENDMENT = 1095;

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    /** Whether jobs may call the YouTube API. */
    public function canCollect(): bool
    {
        return $this->flag('api/enabled') && $this->apiKey() !== '';
    }

    public function apiKey(): string
    {
        return $this->secret(self::PREFIX . 'api/key');
    }

    /**
     * YouTube only allows scores and ratios worked out from its data, and counts kept past 30 days, once its
     * analytics amendment is accepted for the API project.
     */
    public function amendmentAccepted(): bool
    {
        return $this->flag('api/analytics_amendment');
    }

    public function dailyUnits(): int
    {
        return $this->int('api/daily_units', 0, 1000000);
    }

    public function dailySearches(): int
    {
        return $this->int('api/daily_searches', 0, 10000);
    }

    public function region(): string
    {
        $region = strtoupper(trim((string)$this->value('api/region')));
        return preg_match('/^[A-Z]{2}$/', $region) ? $region : 'GB';
    }

    public function searchesPerDay(): int
    {
        return $this->int('collect/searches_per_day', 0, 100);
    }

    public function channelsPerNiche(): int
    {
        return $this->int('collect/channels_per_niche', 1, 1000);
    }

    public function minSubscribers(): int
    {
        return $this->int('collect/min_subscribers', 0, PHP_INT_MAX);
    }

    public function maxSubscribers(): int
    {
        return $this->int('collect/max_subscribers', 1, PHP_INT_MAX);
    }

    /** How long snapshots are kept, never past what YouTube allows. */
    public function keepDays(): int
    {
        return $this->int('collect/keep_days', 1,
            $this->amendmentAccepted() ? self::KEEP_WITH_AMENDMENT : self::KEEP_WITHOUT_AMENDMENT);
    }

    /** Views this many times the channel's usual make a video an outlier. */
    public function outlierFrom(): float
    {
        return max(1.0, (float)$this->value('score/outlier_from') ?: 3.0);
    }

    public function smallChannel(): int
    {
        return $this->int('score/small_channel', 1, PHP_INT_MAX);
    }

    public function windowDays(): int
    {
        return $this->int('score/window_days', 7, 365);
    }

    public function claudeEnabled(): bool
    {
        return $this->flag('claude/enabled') && $this->claudeKey() !== '';
    }

    public function claudeKey(): string
    {
        return $this->secret(self::PREFIX . 'claude/api_key') ?: $this->secret(self::SHADOW_KEY);
    }

    public function claudeModel(): string
    {
        return trim((string)$this->value('claude/model')) ?: 'claude-opus-5-5';
    }

    public function claudeEffort(): string
    {
        $effort = (string)$this->value('claude/effort');
        return in_array($effort, ['low', 'medium', 'high'], true) ? $effort : 'medium';
    }

    public function claudeTimeout(): int
    {
        return $this->int('claude/timeout', 60, 1800);
    }

    /** Most YouTube may spend on Claude in a calendar month, in USD, so Shadow's share of the credit is safe. */
    public function claudeMonthlyBudget(): float
    {
        return max(0.0, (float)$this->value('claude/monthly_budget'));
    }

    public function weeklyIdeas(): bool
    {
        return $this->flag('claude/weekly_ideas');
    }

    public function slackIdeas(): bool
    {
        return $this->flag('claude/slack');
    }

    private function value(string $path): mixed
    {
        return $this->config->getValue(self::PREFIX . $path);
    }

    private function flag(string $path): bool
    {
        return (bool)(int)$this->value($path);
    }

    private function int(string $path, int $min, int $max): int
    {
        return min($max, max($min, (int)$this->value($path)));
    }

    private function secret(string $path): string
    {
        $value = trim((string)$this->config->getValue($path));
        return $value === '' ? '' : trim($this->encryptor->decrypt($value));
    }
}
