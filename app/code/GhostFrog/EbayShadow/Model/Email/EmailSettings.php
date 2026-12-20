<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Email;

use GhostFrog\Ebay\Model\HotPicks\Settings as HotPicksSettings;
use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Settings for shadow's emails, under Shadow Trading → Emails. Kept out of the decision snapshot settings
 * because they change who is told, not what shadow decides.
 */
class EmailSettings
{
    private const PREFIX = 'ghostfrog_ebayshadow/email/';
    private const MESSAGES = 'ghostfrog_ebayshadow/general/messages';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly HotPicksSettings $hotPicks
    ) {
    }

    /** The switch over every Shadow email and Slack message. Live Trading and KeyAlert do not use it. */
    public function messagesEnabled(): bool
    {
        return (bool)(int)($this->config->getValue(self::MESSAGES) ?? 1);
    }

    public function eventsEnabled(): bool
    {
        return $this->messagesEnabled() && (bool)(int)$this->config->getValue(self::PREFIX . 'events_enabled');
    }

    public function hourlyEnabled(): bool
    {
        return $this->messagesEnabled() && (bool)(int)$this->config->getValue(self::PREFIX . 'hourly_enabled');
    }

    /** Whether $hour (local, 0–23) is inside the hourly summary window. Equal start and end means all day. */
    public function inHourlyWindow(int $hour): bool
    {
        $start = $this->hour('hourly_start_hour', 7);
        $end = $this->hour('hourly_end_hour', 23);
        if ($start === $end) {
            return true;
        }
        return $start < $end ? $hour >= $start && $hour < $end : $hour >= $start || $hour < $end;
    }

    /** @return string[] This group's recipients, else the Hot Picks recipients, else the core alert address. */
    public function recipients(): array
    {
        $raw = trim((string)$this->config->getValue(self::PREFIX . 'recipients'));
        if ($raw === '') {
            return $this->hotPicks->recipients();
        }
        return array_values(array_filter(
            array_map('trim', preg_split('/[\s,;]+/', $raw) ?: []),
            static fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        ));
    }

    public function timezone(): string
    {
        return $this->hotPicks->timezone();
    }

    private function hour(string $field, int $default): int
    {
        $value = $this->config->getValue(self::PREFIX . $field);
        return $value === null || $value === '' ? $default : max(0, min(23, (int)$value));
    }
}
