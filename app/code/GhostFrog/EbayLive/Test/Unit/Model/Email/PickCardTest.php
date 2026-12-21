<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Test\Unit\Model\Email;

use GhostFrog\EbayLive\Model\Email\Card;
use GhostFrog\EbayLive\Model\Email\PickCard;
use GhostFrog\EbayLive\Model\Settings;
use GhostFrog\EbayShadow\Model\Email\Format;
use PHPUnit\Framework\TestCase;

final class PickCardTest extends TestCase
{
    /** A PS Vita: a 65.00 bid, which has eBay's buyer fee in it, and 3.38 postage. */
    private static function item(array $changes = []): array
    {
        return $changes + ['title' => 'PS  Vita 1000', 'act_by' => '2026-12-20 10:02:00', 'url' => 'https://www.ebay.co.uk/itm/1',
            'sale_type' => 'auction', 'max_bid' => '65.00', 'reserve' => '68.38', 'current_price' => '61.04',
            'condition_grade' => 'B', 'comp_count' => 41, 'bids_count' => '8', 'predicted_resale' => '109.89',
            'cautious_net' => '85.73', 'evidence_costs' => json_encode(['inbound_postage' => 3.38, 'repair_cost' => 0,
                'cautious_sell_price' => 104.4, 'selling_fee_percent' => 7.3])];
    }

    private static function answer(array $changes = []): array
    {
        return $changes + ['repair' => '0', 'claude_resale' => '105.00', 'reason' => ' Looks genuine. ',
            'red_flags' => '["no photos of the back.","Modded firmware"]',
            'input' => '{"listing":{"photo_urls":["https://i.ebayimg.com/images/g/abc/s-l800.jpg"]}}'];
    }

    public function testWhatYouPayAddsUp(): void
    {
        $facts = PickCard::facts(self::item(), self::answer());
        self::assertSame(['Your bid, eBay\'s buyer fee included' => 65.0, 'Postage to you' => 3.38], $facts['paid']);
        self::assertEqualsWithDelta($facts['all_in'], array_sum($facts['paid']), 0.001);
    }

    public function testProfitIsForWinningAtTheMaximumBid(): void
    {
        $facts = PickCard::facts(self::item(), self::answer());
        // 109.89 less 8.02 in fees, 8 postage, 2.50 packaging and 0.55 for returns leaves 90.82; less 68.38 is 22.44.
        self::assertSame([109.89, 105.0, 104.4], array_column($facts['sales'], 'price'));
        self::assertSame([22.44, 17.91, 17.35], array_column($facts['sales'], 'profit'));
        self::assertSame([17.35, 22.44], $facts['profit']);
    }

    public function testClaudesLowerPriceLowersTheProfit(): void
    {
        self::assertSame(-1.56, PickCard::facts(self::item(), self::answer(['claude_resale' => '84.00']))['profit'][0]);
    }

    public function testClaudesWarningsBecomeAList(): void
    {
        $facts = PickCard::facts(self::item(), self::answer());
        self::assertSame(['No photos of the back', 'Modded firmware'], $facts['watch']);
        self::assertSame('Looks genuine.', $facts['reason']);
        self::assertSame('https://i.ebayimg.com/images/g/abc/s-l300.jpg', $facts['photo']);
        self::assertSame([], $facts['repair']);
    }

    public function testOnlyEbaysOwnPhotosAreShown(): void
    {
        $photo = static fn(string $url): ?string => PickCard::facts(self::item(), self::answer(
            ['input' => json_encode(['listing' => ['photo_urls' => [$url]]])]))['photo'];
        self::assertNull($photo('https://example.com/i.ebayimg.com/s-l800.jpg'));
        self::assertNull($photo('http://i.ebayimg.com/s-l800.jpg'));
    }

    public function testARepairSaysWhatToOrderAndIsPaidFor(): void
    {
        $facts = PickCard::facts(self::item(['condition_grade' => 'F', 'reserve' => '99.68', 'evidence_costs' => json_encode([
            'inbound_postage' => 3.38, 'repair_cost' => 28, 'cautious_sell_price' => 104.4, 'selling_fee_percent' => 7.3])]),
            self::answer(['repair' => '1', 'fault' => 'Worn fan', 'part' => 'Fan', 'part_cost' => '18.00',
                'repair_days' => '4.00', 'success_chance' => '0.700']));
        self::assertSame(28.0, $facts['paid']['The repair, with a little spare']);
        self::assertSame(['Fault' => 'Worn fan', 'Part to order' => 'Fan, about £18.00 with postage',
            'Time' => 'about 4 days', 'Chance it works' => '70%'], $facts['repair']);
    }

    public function testItStillHasItsFiguresWithoutClaudesAnswer(): void
    {
        $facts = PickCard::facts(self::item(['evidence_costs' => null]), null);
        self::assertSame([[], [], null], [$facts['sales'], $facts['watch'], $facts['photo']]);
        self::assertSame([17.35, 17.35], $facts['profit']);
    }

    public function testAnUnknownNumberOfBidsIsNotSaidToBeNone(): void
    {
        $bids = static fn(?string $count): ?int => PickCard::facts(self::item(['bids_count' => $count]), null)['bids'];
        self::assertSame([8, 0, null, null], [$bids('8'), $bids('0'), $bids('null'), $bids(null)]);
    }

    public function testATextSaysWhatToDoInFourShortLines(): void
    {
        $text = fn(array $item, array $answer): array => explode("\n", $this->card()->text(self::item($item), self::answer($answer)));
        self::assertSame(['LIVE: bid up to £65.00 by 10:02', 'PS Vita 1000', 'Pay £68.38 in all. Profit £17 to £22.',
            'https://www.ebay.co.uk/itm/1'], $text([], []));
        $faulty = $text(['sale_type' => 'bin'], ['repair' => '1', 'fault' => 'Fan', 'part' => 'Fan', 'part_cost' => '1',
            'repair_days' => '1', 'success_chance' => '0.5']);
        self::assertSame('LIVE: buy it now for £65.00, by 10:02', $faulty[0]);
        self::assertSame('Faulty, to repair. Pay £68.38 in all. Profit if fixed £17 to £22.', $faulty[2]);
    }

    public function testABuyItNowThatTakesOffersNamesOneToTryFirst(): void
    {
        // 10% under 65.00 is 58.50, so 58 in whole pounds: 7.00 less to pay and 7.00 more profit.
        $facts = PickCard::facts(self::item(['sale_type' => 'bin', 'best_offer' => 'true']), self::answer(), 10.0);
        self::assertSame(['price' => 58.0, 'all_in' => 61.38, 'profit' => [24.35, 29.44]], $facts['offer']);
        // The price to buy at stays as it was.
        self::assertSame([65.0, 68.38, [17.35, 22.44]], [$facts['bid'], $facts['all_in'], $facts['profit']]);
    }

    public function testNoOfferIsSuggestedWhenThereIsNoneToMake(): void
    {
        $offer = static fn(array $item, float $percent): ?float => PickCard::offer(self::item($item), $percent);
        self::assertSame(58.0, $offer(['sale_type' => 'bin', 'best_offer' => 'true'], 10.0));
        self::assertNull($offer(['sale_type' => 'bin', 'best_offer' => 'false'], 10.0), 'the seller takes none');
        self::assertNull($offer(['sale_type' => 'bin'], 10.0), 'a pick from before offers were recorded');
        self::assertNull($offer(['sale_type' => 'auction', 'best_offer' => 'true'], 10.0), 'an auction');
        self::assertNull($offer(['sale_type' => 'bin', 'best_offer' => 'true'], 0.0), 'switched off');
        self::assertNull($offer(['sale_type' => 'bin', 'best_offer' => 'true', 'max_bid' => '1.05'], 10.0), 'nothing under it');
        self::assertNull(PickCard::facts(self::item(['sale_type' => 'bin', 'best_offer' => 'true']), self::answer())['offer']);
    }

    public function testTheOfferIsInTheTextSlackAndEmail(): void
    {
        $item = self::item(['sale_type' => 'bin', 'best_offer' => 'true']);
        $words = 'Takes offers: try £58 first, for a profit of £24 to £29.';
        self::assertSame(['LIVE: buy it now for £65.00, by 10:02', 'PS Vita 1000', 'Pay £68.38 in all. Profit £17 to £22.',
            $words, 'https://www.ebay.co.uk/itm/1'], explode("\n", $this->card()->text($item, self::answer())));
        self::assertSame($words, $this->card()->lines($item, self::answer())[1]);
        self::assertStringContainsString('<br>' . $words, $this->card()->html($item, self::answer()));
        // An auction's messages are as they were.
        self::assertStringNotContainsString('offers', implode("\n", $this->card()->lines(self::item(['best_offer' => 'true']),
            self::answer())) . $this->card()->html(self::item(['best_offer' => 'true']), self::answer()));
    }

    public function testAnOfferOnARepairSaysTheProfitIsIfFixed(): void
    {
        $text = $this->card()->text(self::item(['sale_type' => 'bin', 'best_offer' => 'true']), self::answer(['repair' => '1',
            'fault' => 'Fan', 'part' => 'Fan', 'part_cost' => '1', 'repair_days' => '1', 'success_chance' => '0.5']));
        self::assertStringContainsString('Takes offers: try £58 first, for a profit if fixed of £24 to £29.', $text);
    }

    /** A card that suggests offers 10% under the price, and whose times all read Sun 20 Dec 10:02. */
    private function card(): PickCard
    {
        $format = $this->createStub(Format::class);
        $format->method('when')->willReturn('Sun 20 Dec 10:02');
        $format->method('e')->willReturnCallback(static fn(mixed $text): string => htmlspecialchars((string)$text));
        $settings = $this->createStub(Settings::class);
        $settings->method('offerPercent')->willReturn(10.0);
        return new PickCard($format, new Card($format), $settings);
    }
}
