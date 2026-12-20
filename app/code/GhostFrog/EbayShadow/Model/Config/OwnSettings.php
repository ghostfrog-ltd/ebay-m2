<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Config;

use InvalidArgumentException;

/** The settings one Shadow changes: checks them from its form and puts them in words. Pure, for tests. */
final class OwnSettings
{
    /** Lowest and highest allowed value; null is no limit. */
    private const RANGES = [
        'capital/max_item_percent' => [1, 100],
        'capital/max_category_percent' => [1, 100],
        'capital/min_cautious_profit' => [0, null],
        'capital/min_roi_percent' => [0, null],
        'evidence/min_grade_confidence' => [0, 1],
        'evidence/min_comparables' => [1, null],
        'evidence/max_price_age_hours' => [0.1, null],
        'evidence/cautious_discount_percent' => [0, 99],
        'claude/daily_limit' => [0, null],
    ];

    /** A setting's field name in the form, which cannot hold a slash. */
    public static function field(string $key): string
    {
        return str_replace('/', '__', $key);
    }

    /**
     * The settings to store: those filled in on the form. A blank one is left out, so it follows the main setting.
     *
     * @param array<string, mixed> $form Field name => value.
     * @return array<string, string|list<string>>
     * @throws InvalidArgumentException When a value cannot be used.
     */
    public static function fromForm(array $form): array
    {
        $own = [];
        foreach (Settings::SHADOW_OVERRIDABLE as $key => $label) {
            $type = Settings::FIELDS[$key];
            $value = Settings::cast($form[self::field($key)] ?? '', $type === 'list' ? 'list' : 'text');
            if ($value === '' || $value === []) {
                continue;
            }
            if (in_array($type, ['int', 'limit', 'float'], true)) {
                [$min, $max] = self::RANGES[$key];
                if (!is_numeric($value) || ($type !== 'float' && (float)$value !== floor((float)$value))
                    || $value < $min || ($max !== null && $value > $max)) {
                    throw new InvalidArgumentException(sprintf('%s must be a %snumber %s.', $label,
                        $type === 'float' ? '' : 'whole ', $max === null ? "of $min or more" : "from $min to $max"));
                }
            } elseif ($type === 'bool' && !in_array($value, ['0', '1'], true)) {
                throw new InvalidArgumentException("$label must be yes or no.");
            } elseif ($type === 'map') {
                self::checkGradeRisk($label, Settings::map($value));
            }
            $own[$key] = $value;
        }
        return $own;
    }

    /** The changed settings in words, for the Shadows grid. */
    public static function describe(array $own): string
    {
        $words = [];
        foreach (array_intersect_key(Settings::SHADOW_OVERRIDABLE, $own) as $key => $label) {
            $words[] = $label . ': ' . self::value($key, $own[$key]);
        }
        return $words === [] ? 'All main settings' : implode('; ', $words);
    }

    /** One setting's value in words, whether a Shadow's own or the main one. */
    public static function value(string $key, mixed $value): string
    {
        $value = Settings::cast($value, Settings::FIELDS[$key]);
        return match (true) {
            is_bool($value) => $value ? 'Yes' : 'No',
            $value === [] => 'All',
            is_array($value) && array_is_list($value) => implode(', ', $value),
            is_array($value) => implode(', ', array_map(static fn($name, $item): string => "$name:$item",
                array_keys($value), $value)),
            default => (string)$value,
        };
    }

    private static function checkGradeRisk(string $label, array $risk): void
    {
        foreach ($risk ?: ['' => ''] as $grade => $percent) {
            if (!in_array($grade, ['A', 'B', 'C'], true) || !is_float($percent) || $percent < 0 || $percent > 99) {
                throw new InvalidArgumentException("$label must be grade and percent pairs, such as A:3,B:5,C:10.");
            }
        }
    }
}
