<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\HotPicks;

use Magento\Framework\App\Config\ScopeConfigInterface;

/** Hot Picks settings: which picks count as hot, and when the digest email goes out. */
final class Settings
{
    private const PREFIX = 'ghostfrog_ebay/hot_picks/';

    /** List key => label, in the order picks are taken. A listing is shown once, under the first list it meets. */
    public const LISTS = [
        'working' => 'Opportunities',
        'faulty' => 'Faulty',
        'best_offer' => 'Best Offer',
        'accessories' => 'Accessories',
    ];

    public const RANK_PROFIT = 'profit';
    public const RANK_ROI = 'roi';
    public const RANK_ENDING = 'ending';

    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function enabled(): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'enabled');
    }

    public function emailEnabled(): bool
    {
        return $this->enabled() && $this->config->isSetFlag(self::PREFIX . 'email_enabled');
    }

    /** Whether the email waits for a new or price-dropped pick, rather than sending the full list each time. */
    public function emailOnlyNew(): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'email_only_new');
    }

    public function sendEveryMinutes(): int
    {
        return $this->number('send_every_minutes', 3, 1, 1440);
    }

    /** How many picks the list contributes; 0 leaves the list out. */
    public function count(string $list): int
    {
        return $this->number($list . '_count', 5, 0, 50);
    }

    public function minProfit(string $list): float
    {
        return (float)$this->config->getValue(self::PREFIX . $list . '_min_profit');
    }

    public function minRoi(string $list): float
    {
        return (float)$this->config->getValue(self::PREFIX . $list . '_min_roi');
    }

    public function minComps(string $list): int
    {
        return $this->number($list . '_min_comps', 5, 0, 10000);
    }

    /** Auctions ending further away than this are left out; 0 shows every auction. */
    public function auctionHours(): int
    {
        return $this->number('auction_hours', 24, 0, 720);
    }

    public function skipPending(): bool
    {
        return $this->config->isSetFlag(self::PREFIX . 'skip_pending');
    }

    public function rankBy(): string
    {
        $rank = (string)$this->config->getValue(self::PREFIX . 'rank_by');
        return in_array($rank, [self::RANK_ROI, self::RANK_ENDING], true) ? $rank : self::RANK_PROFIT;
    }

    /** A pick already emailed is sent again once its price falls by this percentage; 0 never re-sends. */
    public function resendDropPercent(): float
    {
        return max(0.0, min(100.0, (float)$this->config->getValue(self::PREFIX . 'resend_drop_percent')));
    }

    public function windowStart(): int
    {
        return $this->number('window_start_hour', 7, 0, 23);
    }

    public function windowEnd(): int
    {
        return $this->number('window_end_hour', 23, 0, 23);
    }

    public function timezone(): string
    {
        $tz = trim((string)$this->config->getValue('ghostfrog_ebay/scraping/gf_scrape_tz'));
        return $tz !== '' && in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'Europe/London';
    }

    /** Whether $hour (local, 0–23) falls inside the send window. Equal start and end means all day. */
    public function inWindow(int $hour): bool
    {
        $start = $this->windowStart();
        $end = $this->windowEnd();
        if ($start === $end) {
            return true;
        }
        return $start < $end ? $hour >= $start && $hour < $end : $hour >= $start || $hour < $end;
    }

    /** @return string[] */
    public function recipients(): array
    {
        $raw = trim((string)$this->config->getValue(self::PREFIX . 'recipients'));
        if ($raw === '') {
            $raw = (string)$this->config->getValue('ghostfrog_ebay/email/alert_to');
        }
        return array_values(array_filter(
            array_map('trim', preg_split('/[\s,;]+/', $raw) ?: []),
            static fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        ));
    }

    private function number(string $field, int $default, int $min, int $max): int
    {
        $value = $this->config->getValue(self::PREFIX . $field);
        if ($value === null || trim((string)$value) === '' || !is_numeric($value)) {
            return $default;
        }
        return max($min, min($max, (int)$value));
    }
}
