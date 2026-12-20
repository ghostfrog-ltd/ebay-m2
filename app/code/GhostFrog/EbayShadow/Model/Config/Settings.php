<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Effective shadow settings: Stores > Configuration > GhostFrog > Shadow Trading, with a Shadow's own on top.
 *
 * resolve() returns a plain typed array. Decisions store it as their settings snapshot, and every later step
 * for that decision reads the snapshot, never the live config, so changing a setting never rewrites results.
 */
class Settings
{
    public const SECTION = 'ghostfrog_ebayshadow';
    public const MODE_OFF = 'off';
    public const MODE_SHADOW = 'shadow';

    /** Setting key => type. Keys are group/field under the section. */
    public const FIELDS = [
        'general/mode' => 'string',
        'general/categories' => 'list',
        'general/decision_window_minutes' => 'int',
        'general/void_after_days' => 'int',
        'general/buy_now' => 'bool',
        'capital/default_capital' => 'float',
        'capital/max_item_percent' => 'float',
        'capital/max_category_percent' => 'float',
        'capital/min_cautious_profit' => 'float',
        'capital/min_roi_percent' => 'float',
        'evidence/min_grade_confidence' => 'float',
        'evidence/min_comparables' => 'int',
        'evidence/max_price_age_hours' => 'float',
        'evidence/cautious_discount_percent' => 'float',
        'evidence/grade_risk' => 'map',
        'inbound/seller_dispatch_days' => 'float',
        'inbound/delivery_days' => 'map',
        'outbound/listing_days' => 'float',
        'outbound/dispatch_days' => 'float',
        'outbound/delivery_days' => 'float',
        'outbound/postage' => 'map',
        'outbound/category_bands' => 'map',
        'outbound/packaging' => 'float',
        'costs/per_order_fee' => 'float',
        'costs/payout_delay_days' => 'float',
        'costs/return_window_days' => 'float',
        'costs/returns_rate_percent' => 'float',
        'sell/forward_window_days' => 'int',
        'sell/statistic' => 'string',
        'sell/min_forward_sales' => 'int',
        'sell/max_days_to_sell' => 'float',
        'sell/max_hold_days' => 'float',
        'sell/stale_action' => 'string',
        'sell/stale_markdown_percent' => 'float',
        'alerts/slack_on_buy' => 'bool',
        'alerts/daily_summary' => 'bool',
        'claude/must_agree' => 'bool',
        'claude/use_claude_bid' => 'bool',
        'claude/repairs_enabled' => 'bool',
        'claude/repair_buffer' => 'float',
        'claude/daily_limit' => 'limit',
    ];

    /**
     * Settings each Shadow may change, with their labels: how it chooses and how much it risks. Costs, delivery
     * times and how a sale is simulated stay the same for every Shadow, so their results can be compared.
     */
    public const SHADOW_OVERRIDABLE = [
        'general/categories' => 'Categories',
        'general/buy_now' => 'Buy It Now',
        'capital/max_item_percent' => 'Max % of Pot per Item',
        'capital/max_category_percent' => 'Max % of Pot per Category',
        'capital/min_cautious_profit' => 'Min Cautious Profit',
        'capital/min_roi_percent' => 'Min ROI %',
        'evidence/min_grade_confidence' => 'Min Grade Confidence',
        'evidence/min_comparables' => 'Min Comparables',
        'evidence/max_price_age_hours' => 'Max Price Age (Hours)',
        'evidence/cautious_discount_percent' => 'Cautious Discount %',
        'evidence/grade_risk' => 'Grade-Risk Discount %',
        'claude/must_agree' => 'Claude Must Agree',
        'claude/use_claude_bid' => "Bid Claude's Max Bid",
        'claude/repairs_enabled' => 'Repairs',
        'claude/daily_limit' => 'Claude Questions per Day',
    ];

    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    public function mode(): string
    {
        return $this->raw('general/mode') === self::MODE_SHADOW ? self::MODE_SHADOW : self::MODE_OFF;
    }

    public function isActive(): bool
    {
        return $this->mode() === self::MODE_SHADOW;
    }

    /** Shadow List: whether shadow picks from it, how far ahead it looks, and the profit an item needs to be on it. */
    public function listEnabled(): bool
    {
        return (bool)(int)$this->raw('list/enabled');
    }

    public function listWindowMinutes(): int
    {
        return max(1, (int)$this->raw('list/window_minutes'));
    }

    public function listMinProfit(): float
    {
        return (float)$this->raw('list/min_profit');
    }

    public function listMinRoiPercent(): float
    {
        return (float)$this->raw('list/min_roi_percent');
    }

    /** A Shadow's own settings as stored: JSON text, or already an array. */
    public static function decode(array|string|null $own): array
    {
        $own = is_string($own) ? json_decode($own, true) : $own;
        return is_array($own) ? $own : [];
    }

    /** @param array<string, mixed>|string|null $own A Shadow's own settings, as stored. None gives the main ones. */
    public function resolve(array|string|null $own = null): array
    {
        $own = self::decode($own);
        $settings = [];
        foreach (self::FIELDS as $key => $type) {
            $value = $this->raw($key);
            if (isset(self::SHADOW_OVERRIDABLE[$key]) && !in_array($own[$key] ?? null, [null, '', []], true)) {
                $value = $own[$key];
            }
            $settings[$key] = self::cast($value, $type);
        }
        // There is no live mode in this build: anything but "shadow" is off.
        $settings['general/mode'] = $settings['general/mode'] === self::MODE_SHADOW ? self::MODE_SHADOW : self::MODE_OFF;
        return $settings;
    }

    public static function cast(mixed $value, string $type): mixed
    {
        return match ($type) {
            'int' => (int)$value,
            'limit' => trim((string)$value) === '' ? null : (int)$value,
            'float' => (float)$value,
            'bool' => (bool)(int)$value,
            'list' => array_values(array_filter(array_map('trim', is_array($value) ? $value : explode(',', (string)$value)),
                static fn(string $item): bool => $item !== '')),
            'map' => is_array($value) ? $value : self::map((string)$value),
            default => trim((string)$value),
        };
    }

    /** Parses "key:value" pairs separated by commas or new lines. */
    public static function map(string $value): array
    {
        $map = [];
        foreach (preg_split('/[\r\n,]+/', $value) as $pair) {
            [$key, $item] = array_pad(array_map('trim', explode(':', $pair, 2)), 2, '');
            if ($key !== '' && $item !== '') {
                $map[$key] = is_numeric($item) ? (float)$item : $item;
            }
        }
        return $map;
    }

    private function raw(string $key): mixed
    {
        return $this->config->getValue(self::SECTION . '/' . $key);
    }
}
