<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\Research;

use DateTimeImmutable;
use GhostFrog\Ebay\Model\Collection\ListingSummary;
use GhostFrog\Ebay\Model\Research\Snapshots;
use PHPUnit\Framework\TestCase;

class SnapshotsTest extends TestCase
{
    private static function item(int $available, int $sold, string $price, string $status = 'IN_STOCK'): array
    {
        return [
            'price' => ['value' => $price, 'currency' => 'GBP'],
            'estimatedAvailabilities' => [[
                'estimatedAvailabilityStatus' => $status,
                'estimatedAvailableQuantity' => $available,
                'estimatedSoldQuantity' => $sold,
                'estimatedRemainingQuantity' => $available,
            ]],
        ];
    }

    public function testReadingTakesQuantitiesFromGetItem(): void
    {
        self::assertSame([
            'status' => 'live',
            'availability_status' => 'IN_STOCK',
            'available_quantity' => 9,
            'sold_quantity' => 88,
            'remaining_quantity' => 9,
            'price' => '6.49',
        ], Snapshots::reading(self::item(9, 88, '6.49'), new ListingSummary()));
        self::assertSame('ended', Snapshots::reading(self::item(0, 4, '5', 'OUT_OF_STOCK'), new ListingSummary())['status']);
    }

    public function testVariationListingSumsItsVariations(): void
    {
        $reading = Snapshots::groupReading([
            self::item(2, 3, '3.99'),
            self::item(5, 0, '4.50'),
            self::item(0, 1, '1.99', 'OUT_OF_STOCK'),
        ], new ListingSummary());
        self::assertSame('live', $reading['status']);
        self::assertSame(7, $reading['available_quantity']);
        self::assertSame(4, $reading['sold_quantity']);
        // The sold-out variation's price is not on offer.
        self::assertSame('3.99', $reading['price']);

        $ended = Snapshots::groupReading([self::item(0, 2, '3', 'OUT_OF_STOCK')], new ListingSummary());
        self::assertSame('ended', $ended['status']);
    }

    public function testVariationListingsAreKeptOnlyWhenAsked(): void
    {
        $summary = new ListingSummary();
        $item = [
            'itemId' => 'v1|880131112895|478068121899',
            'itemGroupType' => 'SELLER_DEFINED_VARIATIONS',
            'title' => 'RC body posts',
            'buyingOptions' => ['FIXED_PRICE'],
            'price' => ['value' => '3.99', 'currency' => 'GBP'],
        ];
        $now = new DateTimeImmutable('2026-11-29 00:00:00 UTC');
        self::assertSame('880131112895', $summary->variationGroup($item));
        self::assertNull($summary->normalize($item, 'bin', $now));
        $row = $summary->normalize($item, 'bin', $now, true);
        self::assertTrue(json_decode($row['raw_attrs'], true)[ListingSummary::VARIATION_GROUP]);
        self::assertNull($summary->variationGroup(['itemId' => 'v1|1|0', 'title' => 'single']));
    }
}
