<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\HotPicks;

use GhostFrog\Ebay\Model\Comps\Eligibility;
use GhostFrog\Ebay\Model\ModelKey\Pending;
use GhostFrog\Ebay\Model\ModelKey\Rules\ConsoleAccessories;
use GhostFrog\Ebay\Model\Opportunities\ListingUrl;
use GhostFrog\Ebay\Model\Opportunities\Rows;
use GhostFrog\Ebay\Model\ResourceModel\Listing;
use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/**
 * Picks the best few listings from each opportunity list using the same rules as the list's grid, then the
 * Hot Picks thresholds. A listing is picked once, under the first list (in Settings::LISTS order) it meets.
 */
final class Picker
{
    /**
     * A sold Buy It Now listing just drops out of search, so only a recent price check proves it is still for
     * sale. Picks without one wait for the next email (checks pause when the Browse quota runs low overnight).
     */
    public const CHECKED_WITHIN_MINUTES = 30;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Settings $settings
    ) {
    }

    /**
     * @return array<int, array{list: string, listing_id: int, title: string, url: ?string, sale_type: string,
     *     condition_grade: ?string, price: float, max_safe_buy: ?float, profit: float, roi: ?float,
     *     comp_count: int, best_offer: bool, offer_only: bool, end_time: ?string}>
     *     An offer-only pick's profit and ROI are for a Best Offer at the max safe buy, not the price.
     */
    public function picks(): array
    {
        $picks = [];
        foreach (array_keys(Settings::LISTS) as $list) {
            $count = $this->settings->count($list);
            if ($count === 0) {
                continue;
            }
            $select = $list === 'accessories'
                ? $this->accessories()->where(self::checked())
                : $this->opportunities($list);
            $select = $this->ranked($select, $list, $count, array_column($picks, 'listing_id'));
            foreach ($this->resource->getConnection()->fetchAll($select) as $row) {
                $picks[] = $this->normalise($list, $row);
            }
        }
        return $picks;
    }

    /**
     * Accessory picks still to price-check before an email. The regular price checks cover only opportunities, so
     * Hot Picks checks the top accessories itself. Twice the pick count leaves room for some to have sold.
     *
     * @return int[] listing IDs, best first
     */
    public function uncheckedAccessories(): array
    {
        $count = $this->settings->count('accessories');
        if ($count === 0) {
            return [];
        }
        $select = $this->ranked($this->accessories(), 'accessories', 2 * $count, [])
            ->where('NOT (' . self::checked('p') . ')');
        return array_map('intval', $this->resource->getConnection()->fetchCol(
            $select->reset(Select::COLUMNS)->columns('p.listing_id')
        ));
    }

    private static function checked(string $alias = 'l'): string
    {
        return sprintf(
            'COALESCE(%s.last_price_checked_at >= UTC_TIMESTAMP() - INTERVAL %d MINUTE, 0)',
            $alias,
            self::CHECKED_WITHIN_MINUTES
        );
    }

    private function opportunities(string $list): Select
    {
        $db = $this->resource->getConnection();
        $select = $db->select()
            ->from(['o' => $this->resource->getTableName(Rows::TABLE)], [
                'listing_id', 'title', 'url', 'external_id', 'sale_type', 'condition_grade', 'end_time',
                'best_offer', 'max_safe_buy', 'comp_count',
                'price' => 'o.current_price',
                'offer_only',
                'profit' => new \Zend_Db_Expr('COALESCE(o.offer_profit, o.expected_profit)'),
                'roi' => new \Zend_Db_Expr('COALESCE(o.offer_roi_percent, o.expected_roi_percent)'),
            ])
            ->join(['l' => $this->resource->getTableName(Listing::TABLE)], 'l.id = o.listing_id', [])
            ->where('o.eligible_until > UTC_TIMESTAMP()')
            ->where(Rows::shown('o'))
            ->where(self::checked());
        match ($list) {
            'best_offer' => $select->where('o.best_offer = 1')->where('o.offer_only = 1'),
            'faulty' => $select->where('o.offer_only = 0')->where('o.condition_grade = ?', Eligibility::FAULTY_GRADE),
            default => $select->where('o.offer_only = 0')->where('o.condition_grade <> ?', Eligibility::FAULTY_GRADE),
        };
        return $select;
    }

    /** Mirrors the Accessories grid: profit is the sold median less the price, before fees. */
    private function accessories(): Select
    {
        $db = $this->resource->getConnection();
        $price = "IF(l.sale_type = 'both', l.price_bin_current, l.price_current)";
        return $db->select()
            ->from(['l' => $this->resource->getTableName(Listing::TABLE)], [
                'listing_id' => 'l.id', 'title', 'url', 'external_id', 'sale_type', 'condition_grade', 'end_time',
                'last_price_checked_at',
                'best_offer' => new \Zend_Db_Expr('0'),
                'offer_only' => new \Zend_Db_Expr('0'),
                'max_safe_buy' => new \Zend_Db_Expr('NULL'),
                'comp_count' => 'c.samples',
                'price' => new \Zend_Db_Expr($price),
                'profit' => new \Zend_Db_Expr("ROUND(c.median_final_price - $price, 2)"),
                'roi' => new \Zend_Db_Expr("ROUND(100 * (c.median_final_price - $price) / $price, 1)"),
            ])
            ->join(
                ['c' => $this->resource->getTableName('ghostfrog_ebay_comps')],
                "c.model_key = l.model_key AND c.condition_grade ="
                . " IF(l.condition_grade IN ('A', 'B', 'C'), l.condition_grade, 'B')",
                []
            )
            ->where('l.status = ?', 'live')
            ->where('l.model_key LIKE ?', ConsoleAccessories::PREFIX . '%')
            ->where('l.price_current > 0')
            ->where("l.sale_type = 'bin' OR (l.sale_type = 'both' AND l.price_bin_current > 0)")
            ->where("l.end_time > UTC_TIMESTAMP() OR (l.end_time IS NULL AND l.sale_type = 'bin')")
            ->where(Source::activeListing($this->resource, 'l'));
    }

    /** Wraps the list's select with the thresholds, ranking and limit. */
    private function ranked(Select $inner, string $list, int $count, array $exclude): Select
    {
        if ($this->settings->skipPending()) {
            $inner->where('NOT (' . Pending::sql('l') . ')');
        }
        $select = $this->resource->getConnection()->select()
            ->from(['p' => $inner])
            ->where('p.profit >= ?', $this->settings->minProfit($list))
            ->where('p.comp_count >= ?', $this->settings->minComps($list));
        if ($this->settings->minRoi($list) > 0) {
            $select->where('p.roi >= ?', $this->settings->minRoi($list));
        }
        if ($exclude !== []) {
            $select->where('p.listing_id NOT IN (?)', $exclude);
        }
        $order = match ($this->settings->rankBy()) {
            Settings::RANK_ROI => ['p.roi DESC', 'p.profit DESC'],
            Settings::RANK_ENDING => [new \Zend_Db_Expr('p.end_time IS NULL'), 'p.end_time ASC', 'p.profit DESC'],
            default => ['p.profit DESC'],
        };
        return $select->order([...$order, 'p.listing_id DESC'])->limit($count);
    }

    private function normalise(string $list, array $row): array
    {
        return [
            'list' => $list,
            'listing_id' => (int)$row['listing_id'],
            'title' => (string)$row['title'],
            'url' => ListingUrl::resolve($row['url'], (string)$row['external_id']),
            'sale_type' => (string)$row['sale_type'],
            'condition_grade' => $row['condition_grade'],
            'price' => (float)$row['price'],
            'max_safe_buy' => $row['max_safe_buy'] === null ? null : (float)$row['max_safe_buy'],
            'profit' => (float)$row['profit'],
            'roi' => $row['roi'] === null ? null : (float)$row['roi'],
            'comp_count' => (int)$row['comp_count'],
            'best_offer' => (bool)$row['best_offer'],
            'offer_only' => (bool)$row['offer_only'],
            'end_time' => $row['end_time'],
        ];
    }
}
