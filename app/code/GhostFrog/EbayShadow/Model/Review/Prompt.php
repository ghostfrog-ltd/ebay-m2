<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use GhostFrog\Ebay\Model\ModelKey\Rules\SwitchContents;
use GhostFrog\EbayShadow\Model\Engine\Pricer;
use JsonException;
use RuntimeException;

/**
 * What Claude is asked about one shadow decision, and how its answer is checked. Pure, so it can be tested
 * without a database or an API call. Change VERSION whenever the prompt or input changes, so answers to
 * different questions are never graded together.
 */
final class Prompt
{
    public const VERSION = 'v9';
    /**
     * Earlier versions whose answers still stand, so their listings are not asked again. v8 only took out the
     * figures that differ between Shadows. v9 says that eBay's prices include the buyer fee: until then Claude gave
     * its max bid without the fee, so an earlier answer bids a little low, never too high.
     */
    private const STILL_GOOD = ['v8', 'v7'];
    /** Added to the version when the dock is asked about, so only those listings are asked again. */
    private const DOCK_VERSION = '-dock1';

    /** The costs that are the same for every Shadow; the rest depend on how cautious one is. */
    private const SHARED_COSTS = ['inbound_postage', 'repair_cost', 'repair_days', 'outbound_postage',
        'selling_fee_percent', 'buy_cost_at_expected', 'sales_in_window', 'net_at_predicted_resale', 'packaging',
        'returns_cost'];

    public const SYSTEM = <<<'TXT'
You are the second opinion for a simulated eBay reselling bot in the UK. Prices are in GBP. The bot buys
used items at auction or with Buy It Now and resells them on eBay. It values each item from recent verified sold prices of
the same model and condition grade, then works out a cautious profit after fees, postage, packaging and
a returns allowance.

For each listing you get the seller's photos (when they could be loaded), the listing text, the sold
comparables it used (with their titles), its valuation, its costs and its decision. Judge whether buying this listing, at a price up to the max bid you give, is a good deal for a
reseller.

Check in particular:
- Do the photos match the description and the condition grade? Look closely for cracks, chips, scratches,
  dents, screen burn or marks, missing parts, and anything the text does not mention. The bot's grade
  comes from the text only, so damage that shows only in the photos is exactly what it misses. A grade A
  is like new, B is good used with light wear, C is heavily worn but working; damage means it is worth
  less than those comparables.
- Is the listing really the model and condition being valued, with the main item included? Watch for
  accessories only, boxes only, parts or spares, faults, locks, missing pieces, bundles, or a different
  variant or storage size.
- Do the comparables match this listing, and is their spread or count enough to trust the resale value?
- Is the bot's predicted resale realistic for this exact listing?
- Any warnings listed: they are why the bot's own rules would normally have kept this listing out (a doubtful
  condition check, fault wording in the description, words such as "screen protector" or "no accessories",
  an uncertain model). Many are harmless; check each against the photos and text and say if it matters.
- Anything else a careful reseller would worry about.

Answer "bid" only when you would be happy to buy at up to your max bid. Your max bid is what would be typed
in on eBay: the most you would pay before postage; give 0 when you say "skip". eBay's buyer protection fee is
already in current_price and in any bid, so do not add it. The comparables' sold_for prices are without it: a
private seller's buyer paid about 4% more than sold_for.
For a Buy It Now listing (sale_type "buy_it_now") the price is fixed and the bot would buy it now at
current_price: say "bid" only if it is a good deal at that price. Your max bid is still the most you would
pay; below current_price means no.
resale_estimate is what you expect it to sell for. Keep the reason to one or two plain sentences. List
red flags as short phrases, or none. Confidence is 0 to 1.
TXT;

    /** Added to the instructions when the listing is faulty and repairs are on. */
    public const REPAIR = <<<'TXT'

This listing is FAULTY. The bot has valued it as a working item after repair, using sales of working ones
(resale_estimate should also be the price once repaired). The owner does the repairs; who they are and
what they can do is in the "repair" section. From the photos and text, work out what is most likely
wrong, whether the owner can fix it, which replacement part is needed and what it costs in the UK today
including postage (search the web for current prices, preferring UK eBay or UK sellers), how many days it
takes to get the part and fit it, and the chance the repair works.

Set fixable to false, and say skip, when the fault is unclear, there may be several faults, it needs
board-level work or micro-soldering, or the item is locked, blacklisted, water damaged or missing major
parts. Your max bid must still leave a real profit after the part, buyer costs, selling fees and the risk
that the repair fails. part_cost is the part price plus its postage, in GBP.
TXT;

    /** Added to the instructions when a Nintendo Switch is valued as a full kit with its dock. */
    public const DOCK = <<<'TXT'

This Nintendo Switch is valued as a full kit WITH ITS TV DOCK. One without a dock sells for much less, and
many sellers do not mention that it is missing. Before anything else, look through every photo and the text
for the dock: the stand the console slots into to play on a TV.

Set dock_included to true only when one of this seller's photos shows the TV dock, or the title or description
says it comes with one. A Joy-Con charging dock or grip, a charger, a case, a stock picture, a picture of the
box, or "complete" or "boxed" on its own is not a dock. If the text says the dock is missing, or you cannot
see one and nothing says it is included, set it to false and say skip. In dock_evidence say in a few words
where you saw it (such as "photo 3" or "description lists it"), or why you think there is none.
TXT;

    /** The instructions for one question. */
    public static function system(bool $repair, bool $dock = false): string
    {
        return self::SYSTEM . ($repair ? "\n" . self::REPAIR : '') . ($dock ? "\n" . self::DOCK : '');
    }

    /** @return array<string, mixed> JSON schema for Claude's answer. */
    public static function schema(bool $repair = false, bool $dock = false): array
    {
        // The dock is settled first, so the verdict and prices are written knowing the answer.
        $properties = ($dock ? [
            'dock_evidence' => ['type' => 'string'],
            'dock_included' => ['type' => 'boolean'],
        ] : []) + [
            'verdict' => ['type' => 'string', 'enum' => ['bid', 'skip']],
            'max_bid' => ['type' => 'number'],
            'resale_estimate' => ['type' => 'number'],
            'confidence' => ['type' => 'number'],
            'reason' => ['type' => 'string'],
            'red_flags' => ['type' => 'array', 'items' => ['type' => 'string']],
        ];
        if ($repair) {
            $properties += [
                'fault' => ['type' => 'string'],
                'fixable' => ['type' => 'boolean'],
                'part' => ['type' => 'string'],
                'part_cost' => ['type' => 'number'],
                'repair_days' => ['type' => 'number'],
                'success_chance' => ['type' => 'number'],
            ];
        }
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    /** Whether a decision row was valued as a faulty item to repair. */
    public static function isRepair(array $decision): bool
    {
        return !empty(self::decode($decision['evidence'] ?? null)['repair']);
    }

    /** Whether a decision row was valued as a Switch with its dock, so Claude must find the dock. */
    public static function needsDock(array $decision): bool
    {
        return SwitchContents::keyHasDock((string)($decision['model_key'] ?? ''));
    }

    /** @return list<string> Versions whose answer to the same question can be used, the one asked now first. */
    public static function reusable(bool $dock): array
    {
        return array_map(static fn(string $version): string => $version . ($dock ? self::DOCK_VERSION : ''),
            [self::VERSION, ...self::STILL_GOOD]);
    }

    /** @return list<string> Every version whose answer still stands, with and without the dock. */
    public static function versions(): array
    {
        return [...self::reusable(false), ...self::reusable(true)];
    }

    /** The version of the question, by whether the dock is asked about. */
    public static function version(bool $dock): string
    {
        return self::VERSION . ($dock ? self::DOCK_VERSION : '');
    }

    /**
     * The facts sent for one decision row (as stored, with evidence and settings snapshot as JSON strings).
     *
     * Nothing here comes from one Shadow's own settings, such as its max bid or profit target: its answer is
     * reused for every other Shadow that looks at the same listing.
     *
     * @param array<string, string>|null $text Captured listing text, or null when none.
     * @param array<int, string> $compTitles Comparable listing ID => title.
     * @param list<string> $photoUrls The photos sent with the question, in order.
     * @param string|null $repairer Who does repairs; only used for a faulty listing.
     * @param array{minimum_profit: float, minimum_roi_percent: float}|array{} $target From the main settings.
     */
    public static function input(array $decision, ?array $text, array $compTitles, array $photoUrls = [],
        ?string $repairer = null, array $target = []): array
    {
        $evidence = self::decode($decision['evidence'] ?? null);
        $settings = self::decode($decision['settings_snapshot'] ?? null);
        $listing = $evidence['listing'] ?? [];
        $rows = $evidence['prior_sales']['rows'] ?? [];
        $comps = array_map(static fn(array $row): array => [
            'title' => $compTitles[(int)$row[0]] ?? null,
            'sold_for' => (float)$row[1],
            'ended' => substr((string)$row[2], 0, 10),
        ], array_slice($rows, -60));

        return [
            'listing' => [
                'title' => $decision['title'] ?? null,
                'url' => $decision['url'] ?? null,
                'category' => $decision['category'] ?? null,
                'model_key' => $decision['model_key'] ?? null,
                'condition_grade' => $decision['condition_grade'] ?? null,
                'condition_confidence' => $decision['grade_confidence'] === null ? null : (float)$decision['grade_confidence'],
                'sale_type' => ($decision['sale_type'] ?? 'auction') === 'bin' ? 'buy_it_now' : 'auction',
                'current_price' => (float)$decision['current_price'],
                'bids' => isset($listing['bids_count']) ? (int)$listing['bids_count'] : null,
                // Core's shipping is inbound plus outbound together; the seller charges only the inbound part.
                'seller_postage' => self::sellerPostage($evidence),
                'our_postage_to_buyer' => self::money($evidence['costs']['outbound_postage'] ?? null),
                'ends_utc' => $decision['auction_end_at'] ?? null,
                'text' => $text,
                'photos_attached' => count($photoUrls),
                'photo_urls' => $photoUrls,
            ],
            // Why core's own rules would have kept this listing out; each needs checking against the photos and text.
            'warnings' => self::warnings($evidence['core_flags'] ?? []),
            'comparables' => [
                'grade' => $evidence['repair']['sale_grade'] ?? ($decision['condition_grade'] ?? null),
                'count' => count($rows),
                'statistic' => $settings['sell/statistic'] ?? null,
                'sales' => $comps,
            ],
            'bot' => [
                'predicted_resale' => self::money($decision['predicted_resale'] ?? null),
                'expected_winning_price' => self::money($decision['expected_price'] ?? null),
                'days_to_sell' => $evidence['days_to_sell'] ?? null,
                'costs' => isset($evidence['costs'])
                    ? array_intersect_key($evidence['costs'], array_flip(self::SHARED_COSTS)) : null,
                'minimum_profit' => $target['minimum_profit'] ?? null,
                'minimum_roi_percent' => $target['minimum_roi_percent'] ?? null,
                'decision' => $decision['outcome'] === 'bought' ? 'bid' : 'skip',
                'skip_reason' => $decision['outcome'] === 'bought' ? null : $decision['reason'],
            ],
        ] + (self::isRepair($decision) ? ['repair' => [
            'repairer' => $repairer,
            'listed_grade' => 'faulty',
            'valued_as' => 'working, grade ' . ($evidence['repair']['sale_grade'] ?? 'B') . ', after repair',
            'bot_costs_exclude_the_repair' => true,
        ]] : []);
    }

    /** The media type of a base64 photo, or null when it is not a JPEG, PNG or WebP. */
    public static function mediaType(string $base64): ?string
    {
        $info = @getimagesizefromstring((string)base64_decode($base64, true));
        $type = $info === false ? null : $info['mime'];
        return in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true) ? $type : null;
    }

    /** The question, with the facts as JSON. */
    public static function question(array $input): string
    {
        $buyNow = ($input['listing']['sale_type'] ?? null) === 'buy_it_now';
        $ask = $input['bot']['decision'] === 'bid'
            ? ($buyNow ? 'The bot wants to buy this Buy It Now listing now at its asking price. Would you?'
                : 'The bot has chosen to bid on this listing. Would you?')
            : 'The bot skipped this listing (' . $input['bot']['skip_reason'] . '). Would you bid, and if so up to what?';
        if (isset($input['repair'])) {
            $ask = 'This listing is faulty. The bot wants to buy it' . ($buyNow ? ' now at its Buy It Now price' : '')
                . ', have the owner repair it, and sell it as working. '
                . 'Can the owner fix it, what part is needed and what does it cost, and would you bid, up to what?';
        }
        return $ask . "\n\n" . json_encode($input, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Checks Claude's JSON answer. A full-kit Switch whose dock Claude cannot find is always a skip, whatever
     * its verdict: shadow would value and later sell it against consoles that have one.
     *
     * @return array{verdict: string, max_bid: float, resale_estimate: float, confidence: float, reason: string,
     *     red_flags: list<string>}
     * @throws RuntimeException When the answer is not valid.
     */
    public static function parse(string $text, bool $repair = false, bool $dock = false): array
    {
        try {
            $data = json_decode($text, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('Answer is not JSON: ' . $error->getMessage());
        }
        if (!is_array($data) || !in_array($data['verdict'] ?? null, ['bid', 'skip'], true)) {
            throw new RuntimeException('Answer has no bid or skip verdict.');
        }
        foreach (['max_bid', 'resale_estimate', 'confidence'] as $key) {
            if (!is_int($data[$key] ?? null) && !is_float($data[$key] ?? null)) {
                throw new RuntimeException("Answer has no number for $key.");
            }
        }
        $flags = is_array($data['red_flags'] ?? null) ? $data['red_flags'] : [];
        $reason = trim((string)($data['reason'] ?? ''));
        if ($dock) {
            if (!is_bool($data['dock_included'] ?? null)) {
                throw new RuntimeException('Answer does not say whether a dock is included.');
            }
            if (!$data['dock_included']) {
                $data['verdict'] = 'skip';
                $why = rtrim(trim((string)($data['dock_evidence'] ?? '')), '.');
                $reason = trim('No dock found' . ($why === '' ? '' : " ($why)") . '. ' . $reason);
                array_unshift($flags, 'no dock');
            }
        }
        $repairFields = [];
        if ($repair) {
            if (!is_bool($data['fixable'] ?? null)) {
                throw new RuntimeException('Answer has no fixable flag.');
            }
            foreach (['part_cost', 'repair_days', 'success_chance'] as $key) {
                if (!is_int($data[$key] ?? null) && !is_float($data[$key] ?? null)) {
                    throw new RuntimeException("Answer has no number for $key.");
                }
            }
            $repairFields = [
                'fault' => trim((string)($data['fault'] ?? '')),
                'fixable' => $data['fixable'],
                'part' => trim((string)($data['part'] ?? '')),
                'part_cost' => max(0.0, round((float)$data['part_cost'], 2)),
                'repair_days' => max(0.0, round((float)$data['repair_days'], 2)),
                'success_chance' => min(1.0, max(0.0, (float)$data['success_chance'])),
            ];
            if (!$data['fixable']) {
                $data['verdict'] = 'skip';
            }
        }
        return $repairFields + [
            'verdict' => $data['verdict'],
            'max_bid' => $data['verdict'] === 'skip' ? 0.0 : max(0.0, round((float)$data['max_bid'], 2)),
            'resale_estimate' => max(0.0, round((float)$data['resale_estimate'], 2)),
            'confidence' => min(1.0, max(0.0, (float)$data['confidence'])),
            'reason' => $reason,
            'red_flags' => array_values(array_filter(array_map(static fn($flag): string => trim((string)$flag), $flags),
                static fn(string $flag): bool => $flag !== '')),
        ];
    }

    /** What the seller charges to post the item to us: shadow's inbound postage, as it costed it. */
    private static function sellerPostage(array $evidence): ?float
    {
        if (isset($evidence['costs']['inbound_postage'])) {
            return (float)$evidence['costs']['inbound_postage'];
        }
        $listing = $evidence['listing'] ?? [];
        if (!isset($listing['shipping']) && !isset($listing['inbound_postage'])) {
            return null;
        }
        return Pricer::inboundPostage((float)($listing['shipping'] ?? 0),
            isset($listing['inbound_postage']) ? (float)$listing['inbound_postage'] : null);
    }

    private static function decode(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }
        $data = is_string($json) ? json_decode($json, true) : null;
        return is_array($data) ? $data : [];
    }

    /** @param list<string> $flags Eligibility::assess() flags, in plain words. */
    public static function warnings(array $flags): array
    {
        $words = [
            'title_says_read_description' => 'The title asks buyers to read the description.',
            'model_key_uncertain' => 'The model was not matched with certainty; check it is the model being valued.',
            'text_condition_check_wants_review' => 'The text condition check was unsure and asked for a human review.',
            'visual_condition_check_wants_review' => 'The photo condition check was unsure and asked for a human review.',
            'faulty' => 'The title or eBay condition says faulty, for parts or untested.',
            'fault_wording_in_description' => 'The description mentions a fault (may be a "no faults" type phrase).',
            'severe_damage_grade' => 'A condition check graded it as severely damaged.',
            'condition_unsettled' => 'The condition could not be graded; it is valued as grade B.',
        ];
        return array_values(array_map(static fn(string $flag): string => $words[$flag]
            ?? (str_starts_with($flag, 'mentions: ') ? 'The listing ' . $flag . '.' : $flag), $flags));
    }

    private static function money(mixed $value): ?float
    {
        return $value === null ? null : round((float)$value, 2);
    }
}
