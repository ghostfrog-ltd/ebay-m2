<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Engine;

use GhostFrog\EbayShadow\Model\Engine\Selector;
use PHPUnit\Framework\TestCase;

final class SelectorTest extends TestCase
{
    private static function candidate(int $key, float $score, float $reserve, string $category = 'ebay-apple'): array
    {
        return ['key' => $key, 'category' => $category, 'score' => $score, 'reserve' => $reserve];
    }

    public function testBuysBestScoreFirstUntilCashRunsOut(): void
    {
        $result = Selector::select([
            self::candidate(1, 0.01, 60),
            self::candidate(2, 0.05, 80),
            self::candidate(3, 0.03, 60),
        ], 150, 150, 60, 100);
        self::assertSame('bought', $result[2]['outcome']);
        self::assertSame('bought', $result[3]['outcome']);
        self::assertSame('no_cash', $result[1]['reason']);
    }

    public function testItemCapSkipsAnItemLargerThanItsShareOfThePot(): void
    {
        $result = Selector::select([self::candidate(1, 0.1, 100)], 150, 150, 60, 100);
        self::assertSame(['outcome' => 'skipped', 'reason' => 'item_cap'], $result[1]);
    }

    public function testCategoryCapCountsCashAlreadyCommitted(): void
    {
        $result = Selector::select([
            self::candidate(1, 0.1, 40),
            self::candidate(2, 0.09, 40, 'ebay-consoles'),
        ], 1000, 1000, 60, 10, ['ebay-apple' => 70]);
        self::assertSame('category_cap', $result[1]['reason']);
        self::assertSame('bought', $result[2]['reason']);
    }

    public function testNoCashIsReportedBeforeTheCategoryCap(): void
    {
        $result = Selector::select([self::candidate(1, 0.1, 50)], 20, 150, 60, 30, ['ebay-apple' => 40]);
        self::assertSame('no_cash', $result[1]['reason']);
    }

    public function testCheaperLowerScoringItemStillFitsAfterAnUnaffordableOne(): void
    {
        $result = Selector::select([self::candidate(1, 0.2, 90), self::candidate(2, 0.1, 30)], 50, 150, 60, 100);
        self::assertSame('no_cash', $result[1]['reason']);
        self::assertSame('bought', $result[2]['reason']);
    }

    public function testEqualScoresAreTakenInKeyOrder(): void
    {
        $result = Selector::select([self::candidate(9, 0.1, 50), self::candidate(4, 0.1, 50)], 60, 150, 60, 100);
        self::assertSame('bought', $result[4]['reason']);
        self::assertSame('no_cash', $result[9]['reason']);
    }

    public function testARefusedPickFreesItsCashForTheNextBest(): void
    {
        // The case from 13 Dec: a PS5 took most of £390, Claude refused it, and the Xbox behind it was left as no_cash.
        $asked = [];
        $result = Selector::selectAgreed([self::candidate(1, 0.05, 330), self::candidate(2, 0.04, 260)],
            390, 500, 80, 100, [], static function (int $key) use (&$asked): array {
                $asked[] = $key;
                return $key === 1
                    ? ['agree' => false, 'reserve' => 330, 'result' => ['outcome' => 'skipped', 'reason' => 'claude_skip']]
                    : ['agree' => true, 'reserve' => 260, 'result' => ['outcome' => 'bought', 'reason' => 'bought']];
            });
        self::assertSame([1, 2], $asked);
        self::assertSame('claude_skip', $result[1]['reason']);
        self::assertSame('bought', $result[2]['reason']);
    }

    public function testEachPickIsAskedOnceAndOnlyWhenItFits(): void
    {
        $asked = [];
        $result = Selector::selectAgreed([self::candidate(1, 0.05, 300), self::candidate(2, 0.04, 200)],
            390, 500, 80, 100, [], static function (int $key) use (&$asked): array {
                $asked[] = $key;
                return ['agree' => true, 'reserve' => 300, 'result' => ['outcome' => 'bought', 'reason' => 'bought']];
            });
        self::assertSame([1], $asked);
        self::assertSame('bought', $result[1]['reason']);
        self::assertSame('no_cash', $result[2]['reason']);
    }

    public function testAHigherClaudeBidCanPushTheNextPickOut(): void
    {
        $result = Selector::selectAgreed([self::candidate(1, 0.05, 150), self::candidate(2, 0.04, 200)],
            390, 500, 80, 100, [], static fn(int $key): array => [
                'agree' => true, 'reserve' => $key === 1 ? 250 : 200,
                'result' => ['outcome' => 'bought', 'reason' => 'bought'],
            ]);
        self::assertSame('bought', $result[1]['reason']);
        self::assertSame('no_cash', $result[2]['reason']);
    }

    public function testTakesNoMoreThanTheMostAllowed(): void
    {
        $candidates = [self::candidate(1, 0.3, 10), self::candidate(2, 0.2, 10), self::candidate(3, 0.1, 10)];
        $result = Selector::select($candidates, 150, 150, 60, 100, [], 1);
        self::assertSame(['bought', 'no_slot', 'no_slot'], array_column($result, 'reason'));
        self::assertSame(['no_slot'], array_unique(array_column(Selector::select($candidates, 150, 150, 60, 100, [], 0), 'reason')));
    }

    public function testARefusedPickGivesItsPlaceToTheNext(): void
    {
        $asked = [];
        $result = Selector::selectAgreed([self::candidate(1, 0.3, 10), self::candidate(2, 0.2, 10),
            self::candidate(3, 0.1, 10)], 150, 150, 60, 100, [], static function ($key) use (&$asked): array {
                $asked[] = $key;
                return ['agree' => $key !== 1, 'reserve' => 10.0, 'result' => ['outcome' => 'skipped', 'reason' => 'claude_skip']];
            }, 1);
        self::assertSame([1, 2], $asked);
        self::assertSame(['claude_skip', 'bought', 'no_slot'], [$result[1]['reason'], $result[2]['reason'], $result[3]['reason']]);
    }
}
