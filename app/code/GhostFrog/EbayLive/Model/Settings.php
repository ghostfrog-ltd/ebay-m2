<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model;

use GhostFrog\EbayShadow\Model\Email\EmailSettings;
use Magento\Framework\App\Config\ScopeConfigInterface;

/** Live Trading's settings. How it chooses comes from the Shadow it follows; these are its money and its limits. */
class Settings
{
    private const PREFIX = 'ghostfrog_ebaylive/';

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly EmailSettings $shadowEmail
    ) {
    }

    public function enabled(): bool
    {
        return $this->flag('general/enabled');
    }

    /** The Shadow whose settings Live uses, or null for the main Shadow settings. */
    public function followsShadow(): ?int
    {
        return (int)$this->value('general/follow_shadow') ?: null;
    }

    public function startingMoney(): float
    {
        return round(max(0.0, (float)$this->value('money/starting_money')), 2);
    }

    /** The most one item may cost, with fees, postage and any repair. 0 leaves only the Shadow's share-of-pot limit. */
    public function maxCost(): float
    {
        return max(0.0, (float)$this->value('money/max_cost'));
    }

    /** How many items may be waiting on a bid at once. */
    public function maxOpen(): int
    {
        return max(1, (int)$this->value('money/max_open'));
    }

    /** For Claude's cost, which is charged in dollars. */
    public function dollarsPerPound(): float
    {
        $rate = (float)$this->value('money/dollars_per_pound');
        return $rate > 0 ? $rate : 1.28;
    }

    /** Whether Live may message you at $hour (local, 0 to 23). The same start and end means all day. */
    public function inHours(int $hour): bool
    {
        $from = $this->fromHour();
        $until = max(0, min(23, (int)$this->value('general/until_hour')));
        if ($from === $until) {
            return true;
        }
        return $from < $until ? $hour >= $from && $hour < $until : $hour >= $from || $hour < $until;
    }

    public function fromHour(): int
    {
        return max(0, min(23, (int)$this->value('general/from_hour')));
    }

    public function eventEmails(): bool
    {
        return $this->flag('messages/events_enabled');
    }

    public function hourlyEmail(): bool
    {
        return $this->flag('messages/hourly_enabled');
    }

    public function slackPicks(): bool
    {
        return $this->flag('messages/slack_enabled');
    }

    public function textPicks(): bool
    {
        return $this->flag('messages/text_enabled');
    }

    /** How far under the asking price the offer suggested on a Buy It Now pick is, in percent. 0 suggests none. */
    public function offerPercent(): float
    {
        return max(0.0, min(90.0, (float)$this->value('messages/offer_percent')));
    }

    /** Where the Mac's text helper listens, as the site's container reaches it. */
    public function textHelperUrl(): string
    {
        return (string)$this->value('messages/text_helper_url');
    }

    /** @return string[] Its own recipients, else Shadow's. */
    public function recipients(): array
    {
        $raw = trim((string)$this->value('messages/recipients'));
        if ($raw === '') {
            return $this->shadowEmail->recipients();
        }
        return array_values(array_filter(preg_split('/[\s,;]+/', $raw) ?: [],
            static fn(string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false));
    }

    public function localHour(int $now): int
    {
        return (int)(new \DateTimeImmutable('@' . $now))
            ->setTimezone(new \DateTimeZone($this->shadowEmail->timezone()))->format('G');
    }

    private function flag(string $key): bool
    {
        return (bool)(int)$this->value($key);
    }

    private function value(string $key): mixed
    {
        return $this->config->getValue(self::PREFIX . $key);
    }
}
