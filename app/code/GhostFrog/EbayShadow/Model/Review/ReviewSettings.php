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
