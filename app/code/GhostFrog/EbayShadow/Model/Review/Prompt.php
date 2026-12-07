<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use JsonException;
use RuntimeException;

/**
 * What Claude is asked about one shadow decision, and how its answer is checked. Pure, so it can be tested
 * without a database or an API call. Change VERSION whenever the prompt or input changes, so answers to
 * different questions are never graded together.
 */
final class Prompt
{
    public const VERSION = 'v2';

    public const SYSTEM = <<<'TXT'
You are the second opinion for a simulated eBay reselling bot in the UK. Prices are in GBP. The bot buys
used items at auction and resells them on eBay. It values each item from recent verified sold prices of
the same model and condition grade, then works out a cautious profit after fees, postage, packaging and
a returns allowance.

For each listing you get the seller's photos (when they could be loaded), the listing text, the bot's
extracted facts, the sold comparables it used (with their titles), its valuation, its costs and its
decision. Judge whether buying this listing, at a price up to the max bid you give, is a good deal for a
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
- Anything else a careful reseller would worry about.

Answer "bid" only when you would be happy to buy at up to your max bid. Your max bid is the most you
would pay for the item itself (excluding postage and buyer protection); give 0 when you say "skip".
resale_estimate is what you expect it to sell for. Keep the reason to one or two plain sentences. List
red flags as short phrases, or none. Confidence is 0 to 1.
TXT;

    /** @return array<string, mixed> JSON schema for Claude's answer. */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'verdict' => ['type' => 'string', 'enum' => ['bid', 'skip']],
                'max_bid' => ['type' => 'number'],
                'resale_estimate' => ['type' => 'number'],
                'confidence' => ['type' => 'number'],
                'reason' => ['type' => 'string'],
                'red_flags' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['verdict', 'max_bid', 'resale_estimate', 'confidence', 'reason', 'red_flags'],
            'additionalProperties' => false,
        ];
    }

    /**
     * The facts sent for one decision row (as stored, with evidence and settings snapshot as JSON strings).
     *
     * @param array<string, string>|null $text Captured listing text, or null when none.
     * @param array<int, string> $compTitles Comparable listing ID => title.
     * @param list<string> $photoUrls The photos sent with the question, in order.
     */
    public static function input(array $decision, ?array $text, array $compTitles, array $photoUrls = []): array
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
                'current_price' => (float)$decision['current_price'],
                'bids' => isset($listing['bids_count']) ? (int)$listing['bids_count'] : null,
                'seller_postage' => isset($listing['shipping']) ? (float)$listing['shipping'] : null,
                'ends_utc' => $decision['auction_end_at'] ?? null,
                'text' => $text,
                'photos_attached' => count($photoUrls),
                'photo_urls' => $photoUrls,
            ],
            'extracted_facts' => $evidence['extraction']['fields'] ?? null,
            'comparables' => [
                'grade' => $decision['condition_grade'] ?? null,
                'count' => count($rows),
                'statistic' => $settings['sell/statistic'] ?? null,
                'sales' => $comps,
            ],
            'bot' => [
                'predicted_resale' => self::money($decision['predicted_resale'] ?? null),
                'expected_winning_price' => self::money($decision['expected_price'] ?? null),
                'max_bid' => self::money($decision['max_bid'] ?? null),
                'cautious_profit' => self::money($decision['cautious_profit'] ?? null),
                'roi_percent' => self::money($decision['roi_percent'] ?? null),
                'days_to_sell' => $evidence['days_to_sell'] ?? null,
                'costs' => $evidence['costs'] ?? null,
                'minimum_profit' => $settings['capital/min_cautious_profit'] ?? null,
                'minimum_roi_percent' => $settings['capital/min_roi_percent'] ?? null,
                'decision' => $decision['outcome'] === 'bought' ? 'bid' : 'skip',
                'skip_reason' => $decision['outcome'] === 'bought' ? null : $decision['reason'],
            ],
        ];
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
        $ask = $input['bot']['decision'] === 'bid'
            ? 'The bot has chosen to bid on this listing. Would you?'
            : 'The bot skipped this listing (' . $input['bot']['skip_reason'] . '). Would you bid, and if so up to what?';
        return $ask . "\n\n" . json_encode($input, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Checks Claude's JSON answer.
     *
     * @return array{verdict: string, max_bid: float, resale_estimate: float, confidence: float, reason: string,
     *     red_flags: list<string>}
     * @throws RuntimeException When the answer is not valid.
     */
    public static function parse(string $text): array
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
        return [
            'verdict' => $data['verdict'],
            'max_bid' => $data['verdict'] === 'skip' ? 0.0 : max(0.0, round((float)$data['max_bid'], 2)),
            'resale_estimate' => max(0.0, round((float)$data['resale_estimate'], 2)),
            'confidence' => min(1.0, max(0.0, (float)$data['confidence'])),
            'reason' => trim((string)($data['reason'] ?? '')),
            'red_flags' => array_values(array_filter(array_map(static fn($flag): string => trim((string)$flag), $flags),
                static fn(string $flag): bool => $flag !== '')),
        ];
    }

    private static function decode(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }
        $data = is_string($json) ? json_decode($json, true) : null;
        return is_array($data) ? $data : [];
    }

    private static function money(mixed $value): ?float
    {
        return $value === null ? null : round((float)$value, 2);
    }
}
