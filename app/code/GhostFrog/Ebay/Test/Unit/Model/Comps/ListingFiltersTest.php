<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\Comps;

use GhostFrog\Ebay\Model\Comps\Eligibility;
use GhostFrog\Ebay\Model\Opportunities\Rows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListingFiltersTest extends TestCase
{
    public static function batteryCases(): iterable
    {
        yield 'item specific' => ['Apple iPhone 17 Pro Max Blue New', ['Battery Health' => '91%'], 91];
        yield 'title BH' => ['Apple iPhone 17 Pro Max Blue (91% BH) New', [], 91];
        yield 'title battery health first' => ['iPhone 15 Battery Health 88% Unlocked', [], 88];
        yield 'title 100%' => ['iPhone Air 256GB Immaculate. 100% Battery', [], 100];
        yield 'none' => ['iPhone 15 128GB Black', [], null];
    }

    #[DataProvider('batteryCases')]
    public function testBatteryHealth(string $title, array $attrs, ?int $expected): void
    {
        self::assertSame($expected, Eligibility::batteryHealth($title, $attrs));
    }

    public static function collectionCases(): iterable
    {
        $shipping = ['Browse shippingOptions' => [['shippingCost' => ['value' => '3.38', 'currency' => 'GBP']]]];
        yield 'search gave no shipping option' => ['Xbox Series X 1TB', ['Browse categoryId' => '139971'], true];
        yield 'search gave a shipping option' => ['Xbox Series X 1TB', ['Browse categoryId' => '139971'] + $shipping, false];
        yield 'title cash on collection' => ['iPhone 18 Pro Max CASH ON COLLECTION', [], true];
        yield 'description collection only' => [
            'iPhone 17 Pro 256GB',
            ['Trading Description' => 'Collection only, Harlow'] + $shipping + ['Browse categoryId' => '9355'],
            true,
        ];
        yield 'not from search, no wording' => ['iPhone 17 Pro 256GB', [], false];
    }

    #[DataProvider('collectionCases')]
    public function testCollectionOnly(string $title, array $attrs, bool $expected): void
    {
        self::assertSame($expected, Rows::collectionOnly(['title' => $title, 'raw_attrs' => json_encode($attrs)]));
    }
}
