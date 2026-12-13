<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model;

use GhostFrog\EbayShadow\Model\Engine\Lifecycle;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

/**
 * A pot's cash as append-only movements. The balance is always their sum, never a stored number.
 *
 * Every movement has an idempotency key such as "buy:12", and the table keeps one row per key, so a job that
 * runs twice records each debit or credit once.
 */
class Cash
{
    public const TABLE = 'ghostfrog_ebayshadow_cash_movement';
    public const CAPITAL = 'capital';
    public const BID_RESERVE = 'bid_reserve';
    public const BID_RELEASE = 'bid_release';
    public const BUY_DEBIT = 'buy_debit';
    public const PAYOUT_CREDIT = 'payout_credit';
    public const WRITE_OFF = 'write_off';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return bool True when this call recorded the movement, false when the key was already recorded. */
    public function record(
        int $potId,
        string $type,
        float $amount,
        string $key,
        string $occurredAt,
        ?int $itemId = null,
        ?string $note = null
    ): bool {
        $db = $this->resource->getConnection();
        $inserted = $db->insertOnDuplicate($this->table(), [
            'pot_id' => $potId,
            'item_id' => $itemId,
            'type' => $type,
            'amount' => round($amount, 2),
            'idempotency_key' => $key,
            'occurred_at' => $occurredAt,
            'note' => $note === null ? null : mb_substr($note, 0, 255),
        ], ['idempotency_key']);
        return $inserted === 1;
    }

    public function balance(int $potId, ?string $until = null): float
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->table(), [new Expression('COALESCE(SUM(amount), 0)')])
            ->where('pot_id = ?', $potId);
        if ($until !== null) {
            $select->where('occurred_at <= ?', $until);
        }
        return round((float)$db->fetchOne($select), 2);
    }

    /**
     * What the pot is worth now: its cash plus what it has tied up at cost (bid holds, and items bought but not
     * yet paid out). It starts at the starting capital and moves only when a sale pays out or an item is written
     * off, so profits raise the pot's limits and losses lower them.
     */
    public function potValue(int $potId): float
    {
        $db = $this->resource->getConnection();
        $tied = (float)$db->fetchOne($db->select()->from($this->resource->getTableName(Decisions::ITEMS),
            [new Expression("COALESCE(SUM(IF(stage = 'bidding', reserved, buy_cost)), 0)")])
            ->where('pot_id = ?', $potId)->where('stage IN (?)', Lifecycle::OPEN));
        return round($this->balance($potId) + $tied, 2);
    }

    /** Records the pot's starting capital once. */
    public function ensureCapital(int $potId, float $capital, string $startDate): void
    {
        $this->record($potId, self::CAPITAL, $capital, "capital:$potId", $startDate, null, 'Starting capital');
    }

    /**
     * True once the pot has bought, sold or written off anything. Bid holds and releases do not count: the balance
     * is always a sum, so changing the capital before a buy leaves every figure consistent.
     */
    public function hasTraded(int $potId): bool
    {
        $db = $this->resource->getConnection();
        return (bool)$db->fetchOne($db->select()->from($this->table(), ['movement_id'])->where('pot_id = ?', $potId)
            ->where('type IN (?)', [self::BUY_DEBIT, self::PAYOUT_CREDIT, self::WRITE_OFF])->limit(1));
    }

    /** Rewrites the starting capital movement. Only safe before the pot has bought anything. */
    public function replaceCapital(int $potId, float $capital, string $startDate): void
    {
        $db = $this->resource->getConnection();
        $db->update($this->table(), ['amount' => round($capital, 2), 'occurred_at' => $startDate],
            ['idempotency_key = ?' => "capital:$potId"]);
        $this->ensureCapital($potId, $capital, $startDate);
    }

    /** @return list<array{occurred_at: string, amount: string, type: string}> */
    public function movements(int $potId): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->table(), ['occurred_at', 'amount', 'type'])
            ->where('pot_id = ?', $potId)->order(['occurred_at ASC', 'movement_id ASC']));
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
