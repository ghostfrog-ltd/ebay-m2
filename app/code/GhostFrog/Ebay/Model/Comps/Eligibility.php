<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Comps;

use GhostFrog\Ebay\Model\Condition\Assessment;
use GhostFrog\Ebay\Model\Condition\Stage;
use GhostFrog\Ebay\Model\ModelKey\Classifier;
use GhostFrog\Ebay\Model\ModelKey\Rules\ConsoleAccessories;
use GhostFrog\Ebay\Model\ModelKey\Rules\RcCars;

/**
 * Puts a listing in the comparable group it can be valued against, or none.
 *
 * Working listings go to their model key and effective grade A, B or C. Listings whose title says they are
 * faulty, for parts or untested, or that eBay lists as "For parts or not working", go to the same model key
 * with grade F, so they are only ever compared with other faulty sales and never move a working median.
 * Fault wording found only in the seller's description is too loose to call either way (refurbishers' grading
 * notes mention dead pixels, sellers write "no cracked screen"), so those listings stay out of both groups. Things that are not the whole item (boxes, accessories,
 * parts of a device), job lots and locked devices are in no group at all.
 */
final class Eligibility
{
    public const FAULTY_GRADE = 'F';

    private const FAULTY = '~\b(?:for parts|parts (?:only|missing|(?:or|and) repair)|for spares|spares only|'
        . 'spares\s*(?:(?:or|and|[&/])\s*)?repairs?|(?:for|needs?) repairs?|repair only|'
        . 'faulty|not (?:fully )?working|not starting|dead|scraps?|untested|as[ -]is|grade d|'
        . '(?:cracked|broken|damaged) (?:lcd|display|screen)|(?:screen|touch ?id|mic(?:rophone)?) (?:issue|damage)|'
        // Controller stick drift, but not "anti stick drift" upgrades or "no stick drift" promises.
        . '(?<!anti |anti-|no |zero )(?:stick|joystick|thumbstick|analog|analogue)[- ]?drift(?:s|ing)?(?![- ]free)|'
        . 'drifting (?:sticks?|joysticks?|thumbsticks?|analogs?|analogues?)|(?:has|with|slight|minor|bad|some) drift|'
        . '(?:joy-?cons?|controllers?|gamepads?|pads?)\W+(?:\w+\W+){0,4}?drifting)\b~i';

    private const EXCLUDED = '~\b(?:empty (?:original )?box|box (?:and|&) inserts|'
        . '(?:box|packaging|manual|instructions|stickers|charger|case|housing|shell|cable|adapter|battery|screen) only|'
        . 'logic ?board|screen (?:for|assembly)|'
        . '(?:carrying|protective|travel) cases?|screen protector|usb[ -]?[ac]?(?: to usb[ -]?[ac])? cables?|'
        . '(?:case|cover|charger|cable|dock|keyboard|battery) for|(?:lcd|display|keyboard) assembly|'
        . 'job\s*lot|unit only|no accessories|activation lock(?:ed)?|'
        . '(?:icloud|mdm|bios|password|carrier|network|account)[ -]locked|blacklisted)\b~i';

    /**
     * A spare for the item rather than the item. RC sellers call any genuine spare a "replacement part", and
     * there the part is the product, so the wording does not exclude RC listings.
     */
    private const REPLACEMENT = '~\breplacement (?:part|screen|keyboard|battery|shell|case)\b~i';

    /**
     * An accessory key ("accessory-ps5-controller-official") is the case, charger or cable itself, so only
     * packaging, lots and locks keep it out.
     */
    private const ACCESSORY_EXCLUDED = '~\b(?:empty (?:original )?box|(?:box|packaging) only|job\s*lot|'
        . '(?:icloud|mdm|account)[ -]locked|blacklisted)\b~i';

    /**
     * "Read description" in a title means the seller is pointing at a catch the title leaves out. The
     * description check has passed such listings as new ("Listed as new but explicitly states no box"), so
     * they stay out of the groups until someone has read them.
     */
    private const READ_DESCRIPTION = '~\b(?:please\s+)?(?:read|see|check)\s+(?:the\s+|full\s+)?(?:desc(?:ription)?|details|notes)\b~i';

    public function __construct(private readonly Classifier $classifier)
    {
    }

    public function group(array $listing): ?array
    {
        $key = strtolower(trim((string)$listing['model_key']));
        $title = (string)$listing['title'];
        $attrs = json_decode((string)$listing['raw_attrs'], true);
        $attrs = is_array($attrs) ? $attrs : [];
        $source = (string)(($listing['source_domain'] ?? null) ?: $listing['source']);
        $fields = array_intersect_key($listing, array_flip(['brand', 'model_name', 'storage_gb', 'colour', 'epid']));

        $evidence = $title . ' ' . (string)$listing['raw_attrs'];
        if (self::unknownKey($key)
            || ($listing['review_action'] ?? null) === 'down'
            || preg_match(self::READ_DESCRIPTION, $title)
            || (ConsoleAccessories::isAccessoryKey($key)
                ? preg_match(self::ACCESSORY_EXCLUDED, $evidence)
                : preg_match(self::EXCLUDED, $evidence)
                    || (strtolower($source) !== RcCars::SOURCE && preg_match(self::REPLACEMENT, $evidence)))
        ) {
            return null;
        }

        if (preg_match(self::FAULTY, $evidence)) {
            // Condition checks are skipped: a faulty listing is expected to grade badly.
            if (!self::declaredFaulty($title, $attrs, str_starts_with($key, 'game-'))
                || $this->classifier->key($source, $title, $attrs + $fields) !== $key
            ) {
                return null;
            }
            return [$key, self::FAULTY_GRADE];
        }

        $checks = [];
        foreach (Stage::cases() as $stage) {
            if (!empty($listing[$stage->value . '_review'])) {
                return null;
            }
            $value = $listing[$stage->gradeField()] ?? null;
            if ($value !== null) {
                $checks[] = ['grade' => strtoupper(trim((string)$value)), 'review_required' => false];
            }
        }
        $stored = strtoupper(trim((string)$listing['condition_grade']));
        if ($stored !== '' && !in_array($stored, ['A', 'B', 'C'], true)) {
            return null;
        }
        $grade = Assessment::effective($stored ?: 'B', $checks);
        // A battery below 100% has been used, whatever the title says ("New (91% BH)").
        if ($grade === 'A' && ($health = self::batteryHealth($title, $attrs)) !== null && $health < 100) {
            $grade = 'B';
        }
        if (!in_array($grade, ['A', 'B', 'C'], true)
            || $this->classifier->key($source, $title, $attrs + $fields) !== $key
        ) {
            return null;
        }

        return [$key, $grade];
    }

    /**
     * The looser grouping Shadow assesses with: every listing with a known model key that the owner has not
     * marked down, where Claude's photo check stands in for the rules that keep doubtful listings out of the
     * comparable groups. Anything faulty or severely damaged, by the title, eBay's condition, fault wording in
     * the description or a D grade, is grade F; the rest take their grade as usual, with B when it is unsettled.
     * The flags say what would have kept the listing out of group(), for Claude to check.
     *
     * @return array{0: string, 1: string, 2: list<string>}|null Model key, grade and flags.
     */
    public function assess(array $listing): ?array
    {
        $key = strtolower(trim((string)$listing['model_key']));
        if (self::unknownKey($key) || ($listing['review_action'] ?? null) === 'down') {
            return null;
        }
        $group = $this->group($listing);
        if ($group !== null) {
            return [$group[0], $group[1], []];
        }

        $title = (string)$listing['title'];
        $attrs = json_decode((string)$listing['raw_attrs'], true);
        $attrs = is_array($attrs) ? $attrs : [];
        $evidence = $title . ' ' . (string)$listing['raw_attrs'];
        $source = (string)(($listing['source_domain'] ?? null) ?: $listing['source']);
        $fields = array_intersect_key($listing, array_flip(['brand', 'model_name', 'storage_gb', 'colour', 'epid']));
        $flags = [];
        if (preg_match(self::READ_DESCRIPTION, $title)) {
            $flags[] = 'title_says_read_description';
        }
        $excluded = ConsoleAccessories::isAccessoryKey($key) ? self::ACCESSORY_EXCLUDED : self::EXCLUDED;
        if (preg_match($excluded, $evidence, $match)
            || (strtolower($source) !== RcCars::SOURCE && preg_match(self::REPLACEMENT, $evidence, $match))) {
            $flags[] = 'mentions: ' . strtolower($match[0]) . (preg_match($excluded, $title)
                || preg_match(self::REPLACEMENT, $title) ? ' (title)' : ' (item specifics)');
        }
        if ($this->classifier->key($source, $title, $attrs + $fields) !== $key) {
            $flags[] = 'model_key_uncertain';
        }

        $checks = [];
        foreach (Stage::cases() as $stage) {
            if (!empty($listing[$stage->value . '_review'])) {
                $flags[] = $stage->value . '_condition_check_wants_review';
            }
            $value = $listing[$stage->gradeField()] ?? null;
            if ($value !== null) {
                $checks[] = ['grade' => strtoupper(trim((string)$value)), 'review_required' => false];
            }
        }
        $stored = strtoupper(trim((string)$listing['condition_grade']));
        $grade = Assessment::effective(in_array($stored, ['A', 'B', 'C', 'D'], true) ? $stored : 'B', $checks);

        if (preg_match(self::FAULTY, $evidence)) {
            $flags[] = self::declaredFaulty($title, $attrs, str_starts_with($key, 'game-'))
                ? 'faulty' : 'fault_wording_in_description';
            $grade = self::FAULTY_GRADE;
        } elseif ($grade === 'D' || $stored === self::FAULTY_GRADE) {
            $flags[] = 'severe_damage_grade';
            $grade = self::FAULTY_GRADE;
        } elseif (!in_array($grade, ['A', 'B', 'C'], true)) {
            $flags[] = 'condition_unsettled';
            $grade = 'B';
        }
        return [$key, $grade, $flags];
    }

    private static function unknownKey(string $key): bool
    {
        return $key === '' || str_starts_with($key, 'unknown') || str_contains($key, 'generic')
            || str_contains($key, 'gen-unk') || preg_match('/_[a-d](?:-[a-d])?$/', $key);
    }

    /** Battery health in percent from the item specifics or the title ("91% BH", "Battery Health 88%"). */
    public static function batteryHealth(string $title, array $attrs): ?int
    {
        foreach (['Battery Health', 'Battery Capacity'] as $field) {
            if (is_scalar($attrs[$field] ?? null) && preg_match('~(\d{2,3})\s*%~', (string)$attrs[$field], $m)) {
                return (int)$m[1];
            }
        }
        if (preg_match('~\b(\d{2,3})\s*%\s*(?:bh|b/h|batt(?:ery)?(?:\s+health)?|health)\b~i', $title, $m)
            || preg_match('~\b(?:bh|battery(?:\s+health)?|health)\s*:?\s*(\d{2,3})\s*%~i', $title, $m)) {
            return (int)$m[1];
        }
        return null;
    }

    /**
     * The title says the item is faulty, or eBay lists its condition as for parts or not working.
     * In a game title "dead" is part of the name (Evil Dead, Red Dead Redemption), so it does not count.
     */
    private static function declaredFaulty(string $title, array $attrs, bool $game = false): bool
    {
        if (preg_match(self::FAULTY, $game ? preg_replace('~\bdead\b~i', '', $title) : $title)) {
            return true;
        }
        foreach (['Browse condition', 'Trading ConditionDisplayName'] as $field) {
            if (is_string($attrs[$field] ?? null) && stripos($attrs[$field], 'for parts') !== false) {
                return true;
            }
        }
        return false;
    }
}
