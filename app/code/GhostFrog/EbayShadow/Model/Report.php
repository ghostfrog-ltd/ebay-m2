<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model;

use GhostFrog\EbayShadow\Model\Engine\Lifecycle;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

/** Read-only figures for the dashboard and the daily summary. */
class Report
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Pots $pots,
        private readonly Cash $cash
    ) {
    }

    public function pots(): array
    {
        return $this->pots->all();
    }

    public function summary(int $potId): array
    {
        $db = $this->resource->getConnection();
        $items = $this->table(Decisions::ITEMS);
        $sales = $this->table(Sales::TABLE);
        $decisions = $this->table(Decisions::TABLE);
        $pot = $this->pots->get($potId) ?? [];

        $tied = 0.0;
        foreach ($this->tiedUpByStage($potId) as $stage => $amount) {
            // A sold item is no longer stock: it counts as the payout it is owed.
            $tied += $stage === 'outbound' ? 0.0 : $amount;
        }
        $owed = (float)$db->fetchOne($db->select()->from(['s' => $sales],
            [new Expression('COALESCE(SUM(s.net_proceeds), 0)')])
            ->join(['i' => $items], 'i.item_id = s.item_id', [])->where('s.pot_id = ?', $potId)
            ->where('i.stage = ?', 'outbound'));
        $cash = $this->cash->balance($potId);
        $auctions = $db->fetchPairs($db->select()->from($items, ['stage', new Expression('COUNT(*)')])
            ->where('pot_id = ?', $potId)->group('stage'));
        $won = array_sum(array_intersect_key($auctions, array_flip(array_diff(Lifecycle::STAGES, ['bidding', 'lost', 'void']))));
        $lost = (int)($auctions['lost'] ?? 0);
        $sale = $db->fetchRow($db->select()->from(['s' => $sales], [
            'sold' => new Expression('COUNT(*)'),
            'profitable' => new Expression('SUM(s.realised_profit > 0)'),
            'avg_error' => new Expression('AVG(s.error_percent)'),
            'avg_abs_error' => new Expression('AVG(ABS(s.error_percent))'),
            'avg_days' => new Expression('AVG(s.days_to_sell)'),
        ])->join(['i' => $items], 'i.item_id = s.item_id', [])->where('s.pot_id = ?', $potId)
            ->where("i.stage IN ('outbound', 'paid_out', 'banked', 'written_off')"));
        $profit = static fn(array $stages) => (float)$db->fetchOne($db->select()->from(['s' => $sales],
            [new Expression('COALESCE(SUM(s.realised_profit), 0)')])
            ->join(['i' => $items], 'i.item_id = s.item_id', [])->where('s.pot_id = ?', $potId)
            ->where('i.stage IN (?)', $stages));

        return [
            'name' => $pot['name'] ?? '',
            'status' => $pot['status'] ?? '',
            'starting_capital' => (float)($pot['starting_capital'] ?? 0),
            'cash' => $cash,
            // Counts a profit from the sale. Cash::potValue, which sets the bid limits, waits for the payout.
            'value' => round($cash + $tied + $owed, 2),
            'tied_up' => round($tied, 2),
            'owed' => round($owed, 2),
            'bids' => array_sum($auctions),
            'bought' => (int)$won,
            'lost' => $lost,
            'void' => (int)($auctions['void'] ?? 0),
            'win_rate' => $won + $lost > 0 ? round(100 * $won / ($won + $lost), 1) : null,
            'spend' => (float)$db->fetchOne($db->select()->from($items, [new Expression('COALESCE(SUM(buy_cost), 0)')])
                ->where('pot_id = ?', $potId)->where('buy_cost IS NOT NULL')),
            'sold' => (int)$sale['sold'],
            'hit_rate' => (int)$sale['sold'] > 0 ? round(100 * (int)$sale['profitable'] / (int)$sale['sold'], 1) : null,
            'avg_error' => $sale['avg_error'] === null ? null : round((float)$sale['avg_error'], 1),
            'avg_abs_error' => $sale['avg_abs_error'] === null ? null : round((float)$sale['avg_abs_error'], 1),
            'avg_days_to_sell' => $sale['avg_days'] === null ? null : round((float)$sale['avg_days'], 1),
            'realised' => round($profit(['outbound', 'paid_out', 'banked', 'written_off']), 2),
            'banked' => round($profit(['banked', 'written_off']), 2),
            // Only a count: their profit was worked out before Claude had looked, so a total would mislead.
            'no_cash' => (int)$db->fetchOne($db->select()->from($decisions, [new Expression('COUNT(*)')])
                ->where('pot_id = ?', $potId)->where('outcome = ?', 'skipped')->where('reason = ?', 'no_cash')),
            'days_no_cash' => (int)$db->fetchOne($db->select()->from($this->table(Decisions::RUNS),
                [new Expression('COUNT(DISTINCT DATE(run_at))')])->where('pot_id = ?', $potId)->where('no_cash > 0')),
            'decisions' => (int)$db->fetchOne($db->select()->from($decisions, [new Expression('COUNT(*)')])
                ->where('pot_id = ?', $potId)),
        ];
    }

    /** @return array<string, float> Cash committed per open stage. */
    public function tiedUpByStage(int $potId): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchPairs($db->select()->from($this->table(Decisions::ITEMS), [
            'stage', new Expression("SUM(IF(stage = 'bidding', reserved, buy_cost))"),
        ])->where('pot_id = ?', $potId)->where('stage IN (?)', Lifecycle::OPEN)->group('stage'));
        $result = [];
        foreach (Lifecycle::OPEN as $stage) {
            $result[$stage] = round((float)($rows[$stage] ?? 0), 2);
        }
        return $result;
    }

    /**
     * How far the pot is up or down on its starting money at the end of each day, in percent, from its start to
     * today. Buying only turns cash into stock, so nothing moves it until an item sells or is written off.
     *
     * @return array<string, float> Y-m-d (UTC) => percent.
     */
    public function changeSeries(int $potId): array
    {
        $pot = $this->pots->get($potId);
        $start = (float)($pot['starting_capital'] ?? 0);
        if ($start <= 0) {
            return [];
        }
        $db = $this->resource->getConnection();
        $profits = $db->fetchPairs($db->select()->from(['i' => $this->table(Decisions::ITEMS)],
            [new Expression('DATE(COALESCE(i.sold_at, i.closed_at))'), new Expression('SUM(s.realised_profit)')])
            ->join(['s' => $this->table(Sales::TABLE)], "s.item_id = i.item_id AND s.part_key = 'whole'", [])
            ->where('i.pot_id = ?', $potId)
            ->where('i.stage IN (?)', ['outbound', 'paid_out', 'banked', 'written_off'])
            ->group(new Expression('DATE(COALESCE(i.sold_at, i.closed_at))')));
        $series = [];
        $profit = 0.0;
        $today = strtotime(gmdate('Y-m-d') . ' UTC');
        for ($day = strtotime(substr((string)$pot['start_date'], 0, 10) . ' UTC'); $day <= $today; $day += 86400) {
            $key = gmdate('Y-m-d', $day);
            $profit += (float)($profits[$key] ?? 0);
            $series[$key] = round(100 * $profit / $start, 2);
        }
        return $series;
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
