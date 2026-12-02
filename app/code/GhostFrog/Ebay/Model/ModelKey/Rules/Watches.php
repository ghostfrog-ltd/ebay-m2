<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ModelKey\Rules;

final class Watches extends Rule
{
    /**
     * Item-specific placeholders and catch-all names. None of them names one watch, and a key built on one
     * pools watches worth £40 with ones worth £400 (all G-Shocks, all Seiko 5s), so they never form a key.
     */
    private const GENERIC = [
        'doesnotapply', 'unspecified', 'na', 'none', 'nil', 'other', 'others', 'unknown', 'seedescription',
        'seepictures', 'seephotos', 'watch', 'watches', 'wristwatch', 'mens', 'womens', 'men', 'women', 'ladies',
        'unisex', 'vintage', 'classic', 'automatic', 'auto', 'quartz', 'mechanical', 'manual', 'chronograph',
        'digital', 'analogue', 'analog', 'dress', 'sport', 'sports', 'diver', 'divers', 'type1', 'gshock',
        'seiko5', 'casio', 'seiko', 'kinetic', 'solar', 'ecodrive', 'military', 'pilot', 'field', 'retro',
    ];

    /** Brands whose box and papers move the price enough to keep full sets apart from watch-only sales. */
    private const PROVENANCE_BRANDS = [
        'rolex', 'omega', 'tudor', 'tagheuer', 'breitling', 'cartier', 'iwc', 'panerai', 'longines',
        'jaegerlecoultre', 'audemarspiguet', 'patekphilippe', 'zenith', 'hublot', 'grandseiko',
    ];

    private static function isGeneric(string $value): bool
    {
        $value = self::alphanumeric(mb_strtolower($value));
        return $value === '' || in_array($value, self::GENERIC, true);
    }

    /**
     * Basic string cleaner: None -> "", strip whitespace.
     */
    private static function clean($s): string
    {
        if ($s === null) {
            return '';
        }
        if (is_array($s)) {
            return implode(' ', array_map(static fn($v) => mb_strtolower(self::stringify($v)), self::iterate($s)));
        }
        return trim(self::stringify($s));
    }

    /**
     * Detects Box and Papers. In watches, 'Full Set' is the ultimate price anchor.
     * Scans 'With Original Box/Packaging' and 'With Papers'.
     */
    private static function extractProvenance(array $attrs, string $title): string
    {
        $box = mb_strtolower(self::clean(($attrs['With Original Box/Packaging'] ?? null)));
        $papers = mb_strtolower(self::clean(($attrs['With Papers'] ?? null)));
        $titleLow = mb_strtolower($title);
        $hasBox = ((str_contains($box, 'yes')) || (str_contains($titleLow, 'with box')) || (str_contains($titleLow, 'boxed')));
        $hasPapers = ((str_contains($papers, 'yes')) || (str_contains($titleLow, 'with papers')) || (str_contains($titleLow, 'paperwork')) || (str_contains($titleLow, 'certificate')) || (str_contains($titleLow, 'full set')));
        if ($hasBox && $hasPapers) {
            return 'fullset';
        }
        if ($hasBox) {
            return 'box';
        }
        if ($hasPapers) {
            return 'papers';
        }
        return 'watchonly';
    }

    /**
     * Differentiates between Quartz and Mechanical (Automatic/Manual).
     * Crucial for brands like Seiko or Omega where movement dictates value tiers.
     */
    private static function extractMovement(array $attrs, string $title): string
    {
        $m = mb_strtolower(self::clean(($attrs['Movement'] ?? null)));
        $searchText = $m . ' ' . mb_strtolower($title);
        if (str_contains($searchText, 'kinetic')) {
            return 'kinetic';
        }
        if (str_contains($searchText, 'automatic')) {
            return 'auto';
        }
        if ((str_contains($searchText, 'manual')) || (str_contains($searchText, 'hand-winding'))) {
            return 'manual';
        }
        if ((str_contains($searchText, 'quartz')) || (str_contains($searchText, 'solar'))) {
            return 'quartz';
        }
        return '';
    }

    /**
     * Normalises Brand/Make to compact alphanumeric.
     */
    private static function normaliseBrand($raw): string
    {
        $s = mb_strtolower(self::clean($raw));
        if (!$s || (in_array($s, ['other', 'unbranded', 'does not apply'], true))) {
            return '';
        }
        if (str_contains($s, 'grand seiko') || str_contains($s, 'grandseiko')) {
            return 'grandseiko';
        }
        if (str_contains($s, 'seiko')) {
            return 'seiko';
        }
        if (str_contains($s, 'omega')) {
            return 'omega';
        }
        if (str_contains($s, 'rolex')) {
            return 'rolex';
        }
        if (str_contains($s, 'casio')) {
            return 'casio';
        }
        // G-Shock is a Casio line; one brand keeps "Casio G-Shock" and "G-Shock" listings together.
        if ((str_contains($s, 'g-shock')) || (str_contains($s, 'gshock'))) {
            return 'casio';
        }
        return self::alphanumeric($s);
    }

    /**
     * Infer a known watch brand from title-only Browse rows.
     */
    private static function brandFromTitle(string $title): string
    {
        $titleLow = mb_strtolower($title);
        foreach (['seiko', 'omega', 'rolex', 'casio', 'g-shock', 'gshock'] as $brand) {
            if (self::search('\\b' . preg_quote($brand) . '\\b', $titleLow)) {
                return ((in_array($brand, ['g-shock', 'gshock'], true)) ? 'casio' : str_replace('-', '', $brand));
            }
        }
        return '';
    }

    /**
     * Extracts the high-confidence Reference Number.
     */
    private static function extractReference(array $attrs): string
    {
        $ref = (($attrs['Reference Number'] ?? null) ?: ($attrs['ReferenceNumber'] ?? null));
        if (!$ref) {
            return '';
        }
        if (is_array($ref)) {
            $candidates = array_map(static fn($r) => self::alphanumeric(mb_strtolower(self::stringify($r))), self::iterate($ref));
            $candidates = array_values(array_filter($candidates, static fn($c) => !self::isGeneric($c)));
            return ($candidates ? self::longest($candidates) : '');
        }
        // "V306-6350 / AAAT012 / Y136-6A70" lists case, model and dial codes; the first names the watch.
        $first = preg_split('~[/,;|]~u', self::stringify($ref))[0];
        if (self::isGeneric($first)) {
            return '';
        }
        return self::alphanumeric(mb_strtolower($first));
    }

    /**
     * Casio references end in a colour and market code (GA-2100-1A1ER, A168WE-1YES). Every colour of a model
     * sells for about the same, so the key keeps the model (ga2100, a168we) and drops the code. Casio model
     * numbers have at most four digits, which also splits an unhyphenated GA21001A1ER after ga2100.
     */
    private static function casioModel(array $attrs): string
    {
        $ref = (($attrs['Reference Number'] ?? null) ?: ($attrs['ReferenceNumber'] ?? null));
        $ref = is_array($ref) ? self::stringify(self::iterate($ref)[0] ?? '') : self::stringify($ref ?? '');
        $match = self::search('^\\s*([a-z]{1,4}-?[a-z]?\\d{2,4}[a-z]*)', mb_strtolower($ref));
        return $match ? self::alphanumeric($match->group(1)) : '';
    }

    /**
     * Extract common watch reference codes from title-only rows.
     */
    private static function extractReferenceFromTitle(string $title): string
    {
        $titleLow = mb_strtolower($title);
        $patterns = [
            '\\b([a-z]{2,4}\\d{3,5}[a-z0-9]*)\\b',
            // Seiko style with two digits: SRPG37, SKX007 is caught above. Ahead of the calibre pattern
            // below, because a calibre such as 4R36 is shared by many models.
            '\\b((?!rrp|gmt|ref)[a-z]{3,4}\\d{2}[a-z0-9]*)\\b',
            '\\b([0-9][a-z][0-9]{2}[-\\s]?[0-9a-z]{3,5})\\b',
            // Casio style: GW-A1000, AQ-230, GA-2100. The colour suffix after a second hyphen is left off.
            '\\b([a-z]{1,4}-[a-z]?\\d{3,5}[a-z]*)\\b',
            // Casio digital: A168WEGB, A158WA.
            '\\b([a-z]\\d{3}[a-z]{1,5})\\b',
        ];
        foreach ($patterns as $pattern) {
            $match = self::search($pattern, $titleLow);
            if ($match) {
                return self::alphanumeric($match->group(1));
            }
        }
        return '';
    }

    /**
     * Fallback: Extracts model family if reference is missing.
     */
    private static function normaliseModelCore(array $attrs, string $brand): string
    {
        $m = mb_strtolower(self::clean((($attrs['Model'] ?? null) ?: ($attrs['Watch Model'] ?? null))));
        if (self::isGeneric($m)) {
            return '';
        }
        $tokens = array_map(static fn($t) => self::alphanumeric($t), self::words(str_replace('-', ' ', $m)));
        // Drop the brand however it is written: "Casio", "TAG Heuer", "G-Shock".
        $prefix = '';
        while ($tokens && $brand !== '' && str_starts_with($brand === 'casio' ? 'casiogshock' : $brand, $prefix . $tokens[0])) {
            $prefix .= array_shift($tokens);
        }
        $tokens = array_values(array_filter($tokens, static fn($t) => !self::isGeneric($t)));
        $core = implode('', array_slice($tokens, 0, 2));
        return self::isGeneric($core) ? '' : $core;
    }

    /**
     * Extract a stable model family from title-only watch rows.
     */
    private static function modelFromTitle(string $title, string $brand): string
    {
        $titleLow = mb_strtolower($title);
        $familyTerms = ['flightmaster', 'speedmaster', 'seamaster', 'submariner'];
        foreach ($familyTerms as $term) {
            if (str_contains($titleLow, $term)) {
                return self::alphanumeric($term);
            }
        }
        if ($brand) {
            $afterBrand = self::search('\\b' . preg_quote($brand) . '\\b\\s+([a-z0-9-]{3,18})', $titleLow);
            if ($afterBrand && !self::isGeneric($afterBrand->group(1))) {
                return self::alphanumeric($afterBrand->group(1));
            }
        }
        return '';
    }

    /**
     * Builds canonical watch key: {brand}-{ref_or_model}-{movement, model only}-{provenance, luxury only}
     *
     * Examples: Brand="Seiko", Ref="SKX007" -> "seiko-skx007";
     *           Brand="Omega", Model="Speedmaster", Movement="Manual", Full Set -> "omega-speedmaster-manual-fullset".
     */
    public static function watchModelKey(array $attrs, string $title = ''): ?string
    {
        $brand = (self::normaliseBrand(($attrs['Brand'] ?? null)) ?: self::brandFromTitle($title));
        $ref = (self::extractReference($attrs) ?: self::extractReferenceFromTitle($title));
        if ($brand === 'casio') {
            $ref = self::casioModel($attrs) ?: $ref;
        }
        $model = (self::normaliseModelCore($attrs, $brand) ?: self::modelFromTitle($title, $brand));
        $identity = ($ref ?: $model);
        if (!$brand || !$identity) {
            return self::UNKNOWN_KEY;
        }
        $parts = [$brand, $identity];
        // A reference already fixes the movement; only a model family needs it to tell versions apart.
        $movement = $ref ? '' : self::extractMovement($attrs, $title);
        if ($movement) {
            $parts[] = $movement;
        }
        if (in_array($brand, self::PROVENANCE_BRANDS, true)) {
            $parts[] = self::extractProvenance($attrs, $title);
        }
        return implode('-', $parts);
    }
}
