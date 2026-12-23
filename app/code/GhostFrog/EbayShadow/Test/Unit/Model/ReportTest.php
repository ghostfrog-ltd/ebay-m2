<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model;

use GhostFrog\EbayShadow\Model\Cash;
use GhostFrog\EbayShadow\Model\Pots;
use GhostFrog\EbayShadow\Model\Report;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;

final class ReportTest extends TestCase
{
    /** £290.54 of stock, and two sold items that cost £179.90 and are owed £237.44: up £38.12 with the first sale's loss. */
    public function testASoldItemCountsAtItsPayoutNotItsCost(): void
    {
        $select = $this->createStub(Select::class);
        foreach (['from', 'join', 'where', 'group'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $db = $this->createStub(AdapterInterface::class);
        $db->method('select')->willReturn($select);
        $db->method('fetchPairs')->willReturnOnConsecutiveCalls(
            ['inbound' => '53.56', 'received' => '236.98', 'outbound' => '179.90'],
            ['inbound' => 1, 'received' => 2, 'outbound' => 2, 'paid_out' => 1]
        );
        $db->method('fetchRow')->willReturn(['sold' => 3, 'profitable' => 2, 'avg_error' => null,
            'avg_abs_error' => null, 'avg_days' => null]);
        // What is owed comes first; the other single figures are not looked at here.
        $db->method('fetchOne')->willReturnOnConsecutiveCalls('237.44', '0', '0', '0', '0', '0', '0');
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $resource->method('getTableName')->willReturnArgument(0);
        $pots = $this->createStub(Pots::class);
        $pots->method('get')->willReturn(['name' => 'Pot 1', 'status' => 'running', 'starting_capital' => '500.00']);
        $cash = $this->createStub(Cash::class);
        $cash->method('balance')->willReturn(10.14);

        $summary = (new Report($resource, $pots, $cash))->summary(1);

        self::assertSame(290.54, $summary['tied_up']);
        self::assertSame(237.44, $summary['owed']);
        self::assertSame(538.12, $summary['value']);
    }
}
