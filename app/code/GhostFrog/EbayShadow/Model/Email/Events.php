<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Email;

use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\Engine\ForwardSales;
use GhostFrog\EbayShadow\Model\ResourceModel\Shadow as ShadowResource;
use GhostFrog\EbayShadow\Model\Review\Prompt;
use GhostFrog\EbayShadow\Model\Review\Reviewer;
use GhostFrog\EbayShadow\Model\Sales;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

/**
 * The things shadow has done to each item, worked out from the item's current state, each with a stable key.
 * Comparing keys with those already emailed gives what is new, so no engine code has to raise events.
 */
class Events
{
    public const TABLE = 'ghostfrog_ebayshadow_email_sent';

    public const BID = 'bid';
    public const WON = 'won';
    public const LOST = 'lost';
    public const VOID = 'void';
    public const SOLD = 'sold';
    /** Stages an item is in once its simulated sale date has passed. */
    public const SOLD_STAGES = ['outbound', 'paid_out', 'banked'];
    public const STALE = 'stale';
    public const WRITTEN_OFF = 'written_off';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return list<array{key: string, type: string, item: array}> Every event, oldest item first. */
    public function all(): array
    {
        $events = [];
        foreach ($this->rows() as $row) {
            array_push($events, ...self::fromRow($row));
        }
        return $events;
    }

    /** @return list<array{key: string, type: string, item: array}> Events not yet recorded as emailed. */
    public function unsent(): array
    {
        $events = $this->all();
        if ($events === []) {
            return [];
        }
        $db = $this->resource->getConnection();
        $sent = array_flip($db->fetchCol($db->select()->from($this->resource->getTableName(self::TABLE), ['event_key'])
            ->where('event_key IN (?)', array_column($events, 'key'))));
        return array_values(array_filter($events, static fn (array $e): bool => !isset($sent[$e['key']])));
    }

    /** @param list<array{key: string, item: array}> $events */
    public function markSent(array $events): void
    {
        if ($events === []) {
            return;
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName(self::TABLE),
            array_map(static fn (array $e): array => [
                'event_key' => $e['key'], 'item_id' => (int)$e['item']['item_id'], 'sent_at' => $now,
            ], $events), ['event_key']);
    }

    /**
     * Events one item has reached. Pure, so it can be tested without a database.
     *
     * @return list<array{key: string, type: string, item: array}>
     */
    public static function fromRow(array $row): array
    {
        $id = (int)$row['item_id'];
        $types = [self::BID];
        $stage = (string)$row['stage'];
        if ($stage === 'lost' || $stage === 'void') {
            $types[] = $stage;
        } elseif ($stage !== 'bidding' && $row['price_paid'] !== null) {
            $types[] = self::WON;
        }
        // The sale is worked out ahead of its simulated date, so it only counts once that date has passed.
        if (!empty($row['sale_method']) && $row['sale_method'] !== ForwardSales::WRITE_OFF
            && in_array($stage, self::SOLD_STAGES, true)) {
            $types[] = self::SOLD;
        }
        if ($stage === 'written_off') {
            $types[] = self::WRITTEN_OFF;
        } elseif ((int)($row['stale'] ?? 0) === 1) {
            $types[] = self::STALE;
        }
        return array_map(static fn (string $type): array => ['key' => "$type:$id", 'type' => $type, 'item' => $row],
            $types);
    }

    /** @return list<array> Items with their decision, sale, pot and Shadow, for the events and the hourly summary. */
    public function rows(?array $stages = null): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()
            ->from(['i' => $this->resource->getTableName(Decisions::ITEMS)], [
                'item_id', 'pot_id', 'stage', 'stale', 'final_price', 'price_paid', 'buy_cost', 'auction_result',
                'bought_at', 'planned_sold_at', 'sold_at', 'paid_out_at', 'closed_at',
            ])
            ->join(['d' => $this->resource->getTableName(Decisions::TABLE)], 'd.decision_id = i.decision_id', [
                'shadow_id', 'title', 'url', 'category', 'sale_type', 'condition_grade', 'comp_count',
                'current_price', 'max_bid',
                'predicted_resale', 'cautious_profit', 'roi_percent', 'auction_end_at', 'decided_at',
                'cautious_net' => new Expression("JSON_UNQUOTE(JSON_EXTRACT(d.evidence, '$.costs.net'))"),
            ])
            ->joinLeft(['s' => $this->resource->getTableName(Sales::TABLE)],
                "s.item_id = i.item_id AND s.part_key = 'whole'",
                ['sale_method' => 'method', 'sell_price', 'realised_profit'])
            ->join(['p' => $this->resource->getTableName('ghostfrog_ebayshadow_pot')], 'p.pot_id = i.pot_id',
                ['pot_name' => 'name'])
            ->joinLeft(['w' => $this->resource->getTableName(ShadowResource::TABLE)], 'w.shadow_id = d.shadow_id',
                ['shadow_name' => 'name'])
            ->joinLeft(['r' => $this->resource->getTableName(Reviewer::TABLE)],
                // One answer per item: a decision asked again about the dock has an older answer as well.
                $db->quoteInto('r.review_id = (SELECT MAX(x.review_id) FROM '
                    . $db->quoteIdentifier($this->resource->getTableName(Reviewer::TABLE))
                    . ' x WHERE x.decision_id = i.decision_id AND x.prompt_version IN (?))',
                    Prompt::versions()), [
                    'claude_status' => 'status', 'claude_verdict' => 'verdict', 'claude_max_bid' => 'claude_max_bid',
                    'claude_reason' => 'reason', 'claude_flags' => 'red_flags', 'claude_repair' => 'repair',
                    'claude_fault' => 'fault', 'claude_part' => 'part', 'claude_part_cost' => 'part_cost',
                    'claude_repair_days' => 'repair_days', 'claude_success' => 'success_chance',
                ])
            ->order('i.item_id ASC');
        if ($stages !== null) {
            $select->where('i.stage IN (?)', $stages);
        }
        return array_map([self::class, 'atPricePaid'], $db->fetchAll($select));
    }

    /**
     * The decision's cautious profit was worked out at the price when shadow chose to bid. Once the auction is
     * won, the price paid is known, so the profit is the cautious sale net less what was actually paid.
     */
    public static function atPricePaid(array $row): array
    {
        if (($row['buy_cost'] ?? null) !== null && ($row['cautious_net'] ?? null) !== null) {
            $row['cautious_profit'] = round((float)$row['cautious_net'] - (float)$row['buy_cost'], 2);
        }
        return $row;
    }
}
