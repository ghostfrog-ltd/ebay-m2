<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Settings for Claude's second opinion, under Shadow Trading → Claude Second Opinion. Kept out of the decision
 * snapshot settings: they never change what shadow decides, and the snapshot must never hold the API key.
 */
class ReviewSettings
{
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

    /** Shadow bids only when Claude agrees; off means Claude is asked after the bid and only recorded. */
    public function mustAgree(): bool
    {
        return $this->enabled() && (bool)(int)$this->config->getValue(self::PREFIX . 'must_agree');
    }

    /** When Claude cannot answer (error, no credit, bad key): true bids on shadow's view alone. */
    public function bidWithoutAnswer(): bool
    {
        return $this->config->getValue(self::PREFIX . 'without_answer') === 'bid';
    }

    /** Bid Claude's max bid (up to shadow's break-even) instead of the lower of the two. */
    public function useClaudeBid(): bool
    {
        return $this->mustAgree() && (bool)(int)$this->config->getValue(self::PREFIX . 'use_claude_bid');
    }

    /** Faulty listings are valued as working, and bought only when Claude says the owner can fix them. */
    public function repairsEnabled(): bool
    {
        return $this->mustAgree() && (bool)(int)$this->config->getValue(self::PREFIX . 'repairs_enabled');
    }

    /** Who does the repairs, as Claude is told. */
    public function repairer(): string
    {
        return trim((string)$this->config->getValue(self::PREFIX . 'repairer'))
            ?: 'A home repairer with basic tools who follows online repair guides. No micro-soldering.';
    }

    /** Added to Claude's part price for tools, consumables and the odd mistake. */
    public function repairBuffer(): float
    {
        return max(0.0, (float)$this->config->getValue(self::PREFIX . 'repair_buffer'));
    }

    /** The most new questions Claude is asked in any 24 hours, across all pots. Earlier answers are reused free. */
    public function dailyLimit(): int
    {
        $value = $this->config->getValue(self::PREFIX . 'daily_limit');
        return $value === null || $value === '' ? 25 : max(0, (int)$value);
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
