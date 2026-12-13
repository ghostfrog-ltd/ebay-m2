<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model;

use GhostFrog\EbayShadow\Model\Cash;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;

/**
 * Cash movements are idempotent by key: the table has a unique idempotency_key, and record() writes with
 * INSERT ... ON DUPLICATE KEY UPDATE on that key alone, so a repeat leaves the row as it was.
 */
final class CashTest extends TestCase
{
    public function testRepeatedMovementIsRecordedOnce(): void
    {
        $rows = [];
        $db = $this->createMock(AdapterInterface::class);
        $db->method('insertOnDuplicate')->willReturnCallback(
            function (string $table, array $row, array $update) use (&$rows): int {
                self::assertSame(['idempotency_key'], $update);
                if (isset($rows[$row['idempotency_key']])) {
                    return 0;
                }
                $rows[$row['idempotency_key']] = $row;
                return 1;
            }
        );
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $resource->method('getTableName')->willReturnArgument(0);
        $cash = new Cash($resource);

        self::assertTrue($cash->record(1, Cash::BUY_DEBIT, -95.123, 'buy:7', '2026-11-01 00:00:00', 7));
        self::assertFalse($cash->record(1, Cash::BUY_DEBIT, -95.123, 'buy:7', '2026-11-01 00:00:00', 7));
        self::assertTrue($cash->record(1, Cash::PAYOUT_CREDIT, 140.0, 'payout:7', '2026-11-20 00:00:00', 7));
        self::assertCount(2, $rows);
        self::assertSame(-95.12, $rows['buy:7']['amount']);
    }

    /** £500 start, one item bought for £109.64 and still held: the pot is still worth £500 until it pays out. */
    public function testPotValueIsCashPlusWhatIsTiedUpAtCost(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $db = $this->createMock(AdapterInterface::class);
        $db->method('select')->willReturn($select);
        // Tied up first, then the cash balance (500 - 109.64).
        $db->method('fetchOne')->willReturnOnConsecutiveCalls('109.64', '390.36', '0', '640.00');
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $resource->method('getTableName')->willReturnArgument(0);
        $cash = new Cash($resource);

        self::assertSame(500.0, $cash->potValue(1));
        // Sold and paid out for £249.64 net: £140 profit, nothing tied up.
        self::assertSame(640.0, $cash->potValue(1));
    }
}
