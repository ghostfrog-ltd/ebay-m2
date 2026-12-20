<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Test\Unit\Model\Profit;

use GhostFrog\EbayLedger\Model\Profit\Report;
use PHPUnit\Framework\TestCase;

class ReportTest extends TestCase
{
    public function testEveryGroupAddsUpToTheUnitsProfits(): void
    {
        $unit = ['stock_unit_id' => 1, 'account_id' => 1, 'model_key' => 'switch', 'received_at' => '2026-11-30', 'purchased_at' => '2026-11-27 11:30:03'];
        $sale = ['stock_unit_id' => 1, 'sold' => true, 'sale_account_id' => 1];
        $totals = Report::group([
            ['income' => 60.0, 'profit' => 30.0, 'sold_at' => '2026-12-08 11:28:10'] + $sale,
            ['income' => 50.0, 'profit' => 20.0, 'sold_at' => '2027-01-03 09:00:00'] + $sale,
            ['sold' => false, 'stock_unit_id' => 1],
        ], [
            ['profit' => 18.0] + $unit, // Its sales made 50, less 32 spent on the whole unit.
            ['profit' => -6.8, 'stock_unit_id' => 2, 'model_key' => 'oled'] + $unit, // Sent back.
            ['profit' => null, 'stock_unit_id' => 3] + $unit, // Still in stock.
        ], [1 => 'Main']);
        $this->assertSame([
            '2027-01' => ['income' => 50.0, 'profit' => 20.0, 'sales' => 1],
            '2026-12' => ['income' => 60.0, 'profit' => -2.0, 'sales' => 1],
            '2026-11' => ['income' => 0.0, 'profit' => -6.8, 'sales' => 0],
        ], $totals['month']);
        foreach ($totals as $group) {
            $this->assertSame(11.2, round(array_sum(array_column($group, 'profit')), 2));
        }
        $this->assertSame(18.0, $totals['model']['switch']['profit']);
    }
}
