<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ModelKey\Rules;

final class HondaNc750 extends Rule
{
    private static function clean($s): string
    {
        if ($s === null) {
            return '';
        }
        return trim(self::stringify($s));
    }

    /**
     * Normalise brand to a compact token.
     *
     * NOTE: For ebay-honda-nc750 listings, Brand is often the SELLER (e.g. MOTOPART4U),
     * not Honda. We still include it to distinguish aftermarket suppliers.
     */
    private static function normaliseBrand($raw): string
    {
        $s = mb_strtolower(self::clean($raw));
        if (!$s) {
            return '';
        }
        return self::alphanumeric($s);
    }

    /**
     * Extract the bike family from the compatibility fields, the model and the title. Breakers rarely fill in
     * fitment, but their titles always name the bike ("2016 HONDA NC 750 Headlamp 33110MGSD32").
     *
     * We deliberately collapse everything to:
     *   - nc700x
     *   - nc750x
     *
     * This avoids exploding keys by year ranges.
     */
    private static function extractBikeFamily(array $attrs, string $title): string
    {
        $candidates = [($attrs['Compatible Make'] ?? null), ($attrs['Fitment 1'] ?? null),
            ($attrs['Fitment 2'] ?? null), ($attrs['Model'] ?? null), $title];
        $joined = mb_strtolower(implode(' ', array_map(static fn($c) => self::clean($c), $candidates)));
        if (preg_match('~\bnc[ -]?750~', $joined)) {
            return 'nc750x';
        }
        if (preg_match('~\bnc[ -]?700~', $joined)) {
            return 'nc700x';
        }
        return '';
    }

    /**
     * Extract a stable part identifier: the Manufacturer Part Number or OEM reference, else a Honda part
     * number in the title (five characters, then two groups: 33110-MGS-D32, 33110MGSD32 or 08A70-MGS-D30).
     */
    private static function extractPartToken(array $attrs, string $title): string
    {
        foreach (['Manufacturer Part Number', 'Reference OE/OEM Number'] as $key) {
            $token = self::alphanumeric(mb_strtolower(self::clean(($attrs[$key] ?? null))));
            // "000", "N/A" and "Does not apply" are not part numbers.
            if (strlen($token) >= 4 && preg_match('~\d~', $token) && trim($token, '0') !== ''
                && !in_array($token, ['doesnotapply', 'notapplicable'], true)
            ) {
                return $token;
            }
        }
        return self::hondaPartNumber($title);
    }

    private static function hondaPartNumber(string $text): string
    {
        // Accessory numbers such as 08A70-MGS-D30 carry a letter in the first group.
        if (!preg_match('~\b(\d[0-9a-z]{4})[- ]?([a-z0-9]{3})[- ]?([a-z0-9]{3,4})\b~', mb_strtolower($text), $match)
            || preg_match_all('~\d~', $match[1]) < 4 || !preg_match('~[a-z]~', $match[2])
        ) {
            return '';
        }
        return $match[1] . $match[2] . $match[3];
    }

    /**
     * Canonical model key for ebay-honda-nc750 listings.
     *
     * Output format:
     *
     *     {brand}-{bike}-{part}
     *
     * Examples:
     *     Brand="MOTOPART4U",
     *     Compatible Make="For Honda NC750X",
     *     Manufacturer Part Number="MOT-083"
     *
     *     -> motopart4u-nc750x-mot083
     *
     *     Title="2016 HONDA NC 750 Headlamp 33110MGSD32", no item specifics
     *
     *     -> honda-nc750x-33110mgsd32
     *
     * Notes:
     * - Brand is usually the aftermarket supplier. A listing with no brand but a Honda part number is Honda.
     * - Bike family is collapsed to nc700x / nc750x.
     * - Year range is intentionally ignored.
     */
    public static function hondaNc750ModelKey(array $attrs, string $title = ''): ?string
    {
        $brand = self::normaliseBrand(($attrs['Brand'] ?? null));
        if (in_array($brand, ['unbranded', 'unbrandedgeneric', 'generic', 'doesnotapply', 'na', 'none'], true)) {
            $brand = '';
        }
        $bike = self::extractBikeFamily($attrs, $title);
        $part = self::extractPartToken($attrs, $title);
        if (!$brand && $part !== '' && $part === self::hondaPartNumber($part)) {
            $brand = 'honda';
        }
        if (!$brand || !$bike || !$part) {
            return self::UNKNOWN_KEY;
        }
        return $brand . '-' . $bike . '-' . $part;
    }
}
