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

    public function model(): string
    {
        return trim((string)$this->config->getValue(self::PREFIX . 'model')) ?: 'claude-opus-5-5';
    }

    public function effort(): string
    {
        $effort = (string)$this->config->getValue(self::PREFIX . 'effort');
        return in_array($effort, ['low', 'medium', 'high'], true) ? $effort : 'medium';
    }

    public function nearMisses(): bool
    {
        return (bool)(int)$this->config->getValue(self::PREFIX . 'near_misses');
    }

    public function batch(): int
    {
        return max(1, (int)$this->config->getValue(self::PREFIX . 'batch') ?: 10);
    }

    public function timeout(): int
    {
        return max(20, (int)$this->config->getValue(self::PREFIX . 'timeout') ?: 120);
    }
}
