<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Settings for Claude's second opinion, under Shadow Trading → Claude Second Opinion. The ones that change what a
 * Shadow decides go into its settings through apply(); the rest stay here, as the decision's settings snapshot
 * must never hold the API key.
 */
class ReviewSettings
{
    public const NO_LIMIT = PHP_INT_MAX;

    private const PREFIX = 'ghostfrog_ebayshadow/claude/';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function enabled(): bool
    {
        return (bool)(int)$this->config->getValue(self::PREFIX . 'enabled') && $this->apiKey() !== '';
    }

    public function apiKey(): string
    {
        $value = trim((string)$this->config->getValue(self::PREFIX . 'api_key'));
        return $value === '' ? '' : trim($this->encryptor->decrypt($value));
    }

    /**
     * Settles a Shadow's Claude settings: with Claude switched off or no key they are all off, and repairs and
     * bidding Claude's max bid need Claude to agree first.
     *
     * must_agree: bids only when Claude agrees; off means Claude is asked after the bid and only recorded.
     * repairs: faulty listings are valued as working, and bought only when Claude says the owner can fix them.
     * repair_buffer: added to Claude's part price for tools, consumables and the odd mistake.
     * use_claude_bid: bid Claude's max bid (up to shadow's break-even) instead of the lower of the two.
     *
     * @param array<string, mixed> $settings From Settings::resolve().
     */
    public function apply(array $settings): array
    {
        $mustAgree = $this->enabled() && $settings['claude/must_agree'];
        $repairs = $mustAgree && $settings['claude/repairs_enabled'];
        // Only the settled value is kept, so a snapshot cannot say repairs are on and off at once.
        unset($settings['claude/repairs_enabled']);
        return [
            'claude/must_agree' => $mustAgree,
            'claude/repairs' => $repairs,
            'claude/repair_buffer' => max(0.0, $settings['claude/repair_buffer']),
            'claude/use_claude_bid' => $mustAgree && $settings['claude/use_claude_bid'],
            'claude/bid_without_answer' => $mustAgree && $this->bidWithoutAnswer(),
        ] + $settings;
    }

    /** When Claude cannot answer (error, no credit, bad key): true bids on shadow's view alone. */
    public function bidWithoutAnswer(): bool
    {
        return $this->config->getValue(self::PREFIX . 'without_answer') === 'bid';
    }

    /** Who does the repairs, as Claude is told. */
    public function repairer(): string
    {
        return trim((string)$this->config->getValue(self::PREFIX . 'repairer'))
            ?: 'A home repairer with basic tools who follows online repair guides. No micro-soldering.';
    }

    /**
     * The most new questions Claude is asked in any 24 hours, by Live and all Shadows together. Blank is NO_LIMIT.
     * Earlier answers are reused free.
     */
    public function dailyLimit(): int
    {
        $value = $this->config->getValue(self::PREFIX . 'daily_limit');
        return $value === null || $value === '' ? self::NO_LIMIT : max(0, (int)$value);
    }

    public function model(): string
    {
        return trim((string)$this->config->getValue(self::PREFIX . 'model')) ?: 'claude-opus-5-5';
    }

    public function effort(): string
    {
        $effort = (string)$this->config->getValue(self::PREFIX . 'effort');
        return in_array($effort, ['low', 'medium', 'high'], true) ? $effort : 'medium';
    }

    public function timeout(): int
    {
        return max(20, (int)$this->config->getValue(self::PREFIX . 'timeout') ?: 120);
    }
}
