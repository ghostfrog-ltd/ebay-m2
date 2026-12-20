<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Review;

use GhostFrog\EbayShadow\Model\Review\ClaudeClient;
use GhostFrog\EbayShadow\Model\Review\Prompt;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PromptTest extends TestCase
{
    private static function decision(array $overrides = []): array
    {
        return $overrides + [
            'decision_id' => 1, 'pot_id' => 1, 'listing_id' => 10, 'title' => 'iPhone 14 Pro 128GB',
            'url' => 'https://example.test/1', 'category' => 'phones', 'model_key' => 'iphone-14-pro-128',
            'condition_grade' => 'B', 'grade_confidence' => '0.900', 'current_price' => '200.00',
            'expected_price' => '205.00', 'max_bid' => '240.00', 'predicted_resale' => '330.00',
            'cautious_profit' => '40.00', 'roi_percent' => '18.00', 'outcome' => 'bought', 'reason' => 'bought',
            'auction_end_at' => '2026-12-07 21:00:00',
            'settings_snapshot' => json_encode(['sell/statistic' => 'median', 'capital/min_cautious_profit' => 10.0]),
            'evidence' => json_encode([
                'listing' => ['bids_count' => 3, 'shipping' => 11.38, 'inbound_postage' => 3.38],
                'prior_sales' => ['rows' => [[5, 320.0, '2026-11-01 10:00:00'], [6, 340.0, '2026-11-20 10:00:00']]],
                'days_to_sell' => 6, 'costs' => ['net' => 280.0, 'inbound_postage' => 3.38, 'outbound_postage' => 8.0],
            ]),
        ];
    }

    public function testInputCarriesListingCompsAndBotView(): void
    {
        $input = Prompt::input(self::decision(), ['description' => 'Works fine'], [5 => 'iPhone 14 Pro 128GB Black']);
        self::assertSame('iPhone 14 Pro 128GB', $input['listing']['title']);
        self::assertSame(3, $input['listing']['bids']);
        self::assertSame(['description' => 'Works fine'], $input['listing']['text']);
        self::assertSame(2, $input['comparables']['count']);
        self::assertSame(['title' => 'iPhone 14 Pro 128GB Black', 'sold_for' => 320.0, 'ended' => '2026-11-01'],
            $input['comparables']['sales'][0]);
        self::assertNull($input['comparables']['sales'][1]['title']);
        self::assertSame('bid', $input['bot']['decision']);
        self::assertSame(330.0, $input['bot']['predicted_resale']);
        self::assertSame(0, $input['listing']['photos_attached']);
        self::assertStringContainsString('chosen to bid', Prompt::question($input));
        $withPhotos = Prompt::input(self::decision(), null, [], ['https://i.ebayimg.com/images/g/a/s-l800.jpg']);
        self::assertSame(1, $withPhotos['listing']['photos_attached']);
    }

    public function testTheQuestionIsTheSameWhicheverShadowAsks(): void
    {
        $target = ['minimum_profit' => 10.0, 'minimum_roi_percent' => 10.0];
        $first = self::decision(['shadow_id' => 1]);
        $evidence = json_decode($first['evidence'], true);
        $evidence['costs'] = ['cautious_sell_price' => 280.0, 'grade_risk_percent' => 20, 'fees' => 11.0, 'net' => 250.0]
            + $evidence['costs'];
        $second = self::decision(['shadow_id' => 2, 'pot_id' => 2, 'max_bid' => '300.00', 'cautious_profit' => '4.00',
            'roi_percent' => '2.00', 'evidence' => json_encode($evidence),
            'settings_snapshot' => json_encode(['sell/statistic' => 'median', 'capital/min_cautious_profit' => 1.0])]);

        $input = Prompt::input($first, null, [], [], null, $target);
        self::assertSame($input, Prompt::input($second, null, [], [], null, $target));
        self::assertSame(10.0, $input['bot']['minimum_profit']);
        self::assertArrayNotHasKey('max_bid', $input['bot']);
        self::assertSame(['inbound_postage', 'outbound_postage'], array_keys($input['bot']['costs']));
    }

    public function testEarlierAnswersStillStand(): void
    {
        self::assertSame(['v9', 'v8', 'v7'], Prompt::reusable(false));
        self::assertSame(['v9-dock1', 'v8-dock1', 'v7-dock1'], Prompt::reusable(true));
        self::assertSame(Prompt::version(true), Prompt::reusable(true)[0], 'the one asked now comes first');
    }

    public function testSellerPostageIsTheInboundPartOnly(): void
    {
        $input = Prompt::input(self::decision(), null, []);
        self::assertSame(3.38, $input['listing']['seller_postage']);
        self::assertSame(8.0, $input['listing']['our_postage_to_buyer']);
    }

    public function testSellerPostageFallsBackToTheListingWithoutCosts(): void
    {
        $decision = self::decision();
        $evidence = json_decode($decision['evidence'], true);
        unset($evidence['costs']);
        $input = Prompt::input(['evidence' => json_encode($evidence)] + $decision, null, []);
        self::assertSame(3.38, $input['listing']['seller_postage']);
        self::assertNull($input['listing']['our_postage_to_buyer']);
    }

    public function testNearMissAsksWithTheSkipReason(): void
    {
        $input = Prompt::input(self::decision(['outcome' => 'skipped', 'reason' => 'below_profit', 'max_bid' => null]),
            null, []);
        self::assertSame('skip', $input['bot']['decision']);
        self::assertStringContainsString('skipped this listing (below_profit)', Prompt::question($input));
    }

    public function testParseCleansTheAnswer(): void
    {
        $answer = Prompt::parse(json_encode(['verdict' => 'skip', 'max_bid' => 150, 'resale_estimate' => 300.456,
            'confidence' => 1.4, 'reason' => ' Box only. ', 'red_flags' => ['box only', ' ']]));
        self::assertSame(['verdict' => 'skip', 'max_bid' => 0.0, 'resale_estimate' => 300.46, 'confidence' => 1.0,
            'reason' => 'Box only.', 'red_flags' => ['box only']], $answer);
    }

    public function testParseRejectsBadAnswers(): void
    {
        foreach (['not json', '{"verdict":"maybe"}', '{"verdict":"bid","max_bid":"lots"}'] as $text) {
            try {
                Prompt::parse($text);
                self::fail("Accepted: $text");
            } catch (RuntimeException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testRepairSchemaAndParse(): void
    {
        self::assertArrayNotHasKey('fixable', Prompt::schema()['properties']);
        $schema = Prompt::schema(true);
        self::assertContains('part_cost', $schema['required']);
        self::assertContains('fixable', $schema['required']);
        self::assertStringContainsString('FAULTY', Prompt::system(true));
        self::assertStringNotContainsString('FAULTY', Prompt::system(false));
        self::assertTrue(Prompt::isRepair(['evidence' => '{"repair":{"sale_grade":"B"}}']));
        self::assertFalse(Prompt::isRepair(['evidence' => '{}']));

        $base = ['verdict' => 'bid', 'max_bid' => 60, 'resale_estimate' => 140, 'confidence' => 0.7, 'reason' => 'ok',
            'red_flags' => [], 'fault' => ' Stick drift ', 'part' => 'Joy-Con stick', 'part_cost' => 7.294,
            'repair_days' => 4, 'success_chance' => 1.2];
        $answer = Prompt::parse(json_encode($base + ['fixable' => true]), true);
        self::assertSame('bid', $answer['verdict']);
        self::assertSame(60.0, $answer['max_bid']);
        self::assertSame('Stick drift', $answer['fault']);
        self::assertSame(7.29, $answer['part_cost']);
        self::assertSame(1.0, $answer['success_chance']);

        $answer = Prompt::parse(json_encode($base + ['fixable' => false]), true);
        self::assertSame('skip', $answer['verdict']);
        self::assertSame(0.0, $answer['max_bid']);

        $this->expectException(RuntimeException::class);
        Prompt::parse(json_encode($base), true);
    }

    public function testDockIsAskedOnlyForASwitchValuedAsAFullKit(): void
    {
        foreach (['nintendo-switch-oled', 'nintendo-switch-2', 'nintendo-switch-base', 'nintendo-switch-v1',
            'nintendo-switch-v1-unpatched', 'nintendo-switch-v2'] as $key) {
            self::assertTrue(Prompt::needsDock(['model_key' => $key]), $key);
        }
        foreach (['nintendo-switch-oled-with-joycons', 'nintendo-switch-2-tablet-only', 'nintendo-switch-tablet-only',
            'nintendo-switch-with-joycons', 'nintendo-switch-lite', 'microsoft-xbox-one-x-1tb', ''] as $key) {
            self::assertFalse(Prompt::needsDock(['model_key' => $key]), $key);
        }
        self::assertSame(Prompt::VERSION, Prompt::version(false), 'other listings keep their earlier answers');
        self::assertNotSame(Prompt::VERSION, Prompt::version(true));
        self::assertStringContainsString('WITH ITS TV DOCK', Prompt::system(false, true));
        self::assertStringNotContainsString('WITH ITS TV DOCK', Prompt::system(false));
        self::assertContains('dock_included', Prompt::schema(false, true)['required']);
        self::assertContains('dock_included', Prompt::schema(true, true)['required']);
        self::assertContains('fixable', Prompt::schema(true, true)['required']);
        self::assertNotContains('dock_included', Prompt::schema()['required']);
    }

    public function testNoDockIsAlwaysASkip(): void
    {
        $base = ['dock_evidence' => 'six photos, none shows a dock.', 'verdict' => 'bid', 'max_bid' => 110,
            'resale_estimate' => 120, 'confidence' => 0.8, 'reason' => 'Clean console.', 'red_flags' => ['light wear']];
        $answer = Prompt::parse(json_encode($base + ['dock_included' => false]), false, true);
        self::assertSame('skip', $answer['verdict']);
        self::assertSame(0.0, $answer['max_bid']);
        self::assertSame('No dock found (six photos, none shows a dock). Clean console.', $answer['reason']);
        self::assertSame(['no dock', 'light wear'], $answer['red_flags']);

        $answer = Prompt::parse(json_encode(['dock_included' => true, 'dock_evidence' => 'photo 3'] + $base), false, true);
        self::assertSame('bid', $answer['verdict']);
        self::assertSame(110.0, $answer['max_bid']);
        self::assertSame('Clean console.', $answer['reason']);

        $this->expectException(RuntimeException::class);
        Prompt::parse(json_encode($base), false, true);
    }

    public function testNoCreditDetection(): void
    {
        self::assertTrue(ClaudeClient::isNoCredit(400, 'Your credit balance is too low to access the Anthropic API.'));
        self::assertTrue(ClaudeClient::isNoCredit(402, 'billing'));
        self::assertTrue(ClaudeClient::isNoCredit(429, 'Workspace spend limit reached'));
        self::assertFalse(ClaudeClient::isNoCredit(429, 'Rate limited'));
        self::assertFalse(ClaudeClient::isNoCredit(500, 'Overloaded'));
    }
}
