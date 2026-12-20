<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Test\Unit\Model\Config;

use GhostFrog\EbayShadow\Model\Config\OwnSettings;
use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Review\ReviewSettings;
use InvalidArgumentException;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;

/** What one Shadow changes, on top of the main settings. */
final class ShadowSettingsTest extends TestCase
{
    private function config(array $values = []): ScopeConfigInterface
    {
        $values += [
            'general/mode' => 'shadow', 'general/categories' => null, 'general/buy_now' => '1',
            'capital/min_cautious_profit' => '10', 'evidence/grade_risk' => 'A:3,B:5,C:10', 'sell/statistic' => 'median',
            'claude/enabled' => '1', 'claude/api_key' => 'x', 'claude/must_agree' => '1', 'claude/use_claude_bid' => '1',
            'claude/repairs_enabled' => '1', 'claude/repair_buffer' => '10', 'claude/without_answer' => 'skip',
        ];
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn(string $path): mixed => $values[substr($path, strlen('ghostfrog_ebayshadow/'))] ?? null);
        return $config;
    }

    private function review(array $values = []): ReviewSettings
    {
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnArgument(0);
        return new ReviewSettings($this->config($values), $encryptor);
    }

    public function testAShadowChangesOnlyWhatItSets(): void
    {
        $settings = new Settings($this->config());
        $own = $settings->resolve('{"capital/min_cautious_profit":"5","general/buy_now":"0","general/categories":["ebay-consoles"]}');
        self::assertSame(5.0, $own['capital/min_cautious_profit']);
        self::assertFalse($own['general/buy_now'], 'no is a setting, not a blank');
        self::assertSame(['ebay-consoles'], $own['general/categories']);
        self::assertSame('median', $own['sell/statistic']);
        self::assertSame(10.0, $settings->resolve()['capital/min_cautious_profit']);
        self::assertSame($settings->resolve(), $settings->resolve('{}'));
    }

    public function testAShadowCannotChangeHowSalesAreSimulated(): void
    {
        $settings = new Settings($this->config());
        self::assertSame('median', $settings->resolve(['sell/statistic' => 'lower_quartile'])['sell/statistic']);
    }

    public function testEachShadowHasItsOwnClaudeSettings(): void
    {
        $settings = new Settings($this->config());
        $main = $this->review()->apply($settings->resolve());
        self::assertTrue($main['claude/must_agree'] && $main['claude/repairs'] && $main['claude/use_claude_bid']);
        self::assertFalse($main['claude/bid_without_answer']);

        $alone = $this->review()->apply($settings->resolve(['claude/must_agree' => '0']));
        self::assertFalse($alone['claude/must_agree']);
        self::assertFalse($alone['claude/repairs'], 'repairs need Claude to agree');
        self::assertFalse($alone['claude/use_claude_bid']);

        $working = $this->review()->apply($settings->resolve(['claude/repairs_enabled' => '0']));
        self::assertTrue($working['claude/must_agree']);
        self::assertFalse($working['claude/repairs']);
        self::assertArrayNotHasKey('claude/repairs_enabled', $working);
    }

    public function testABlankQuestionLimitIsNoLimitAndZeroIsNone(): void
    {
        foreach (['' => ReviewSettings::NO_LIMIT, '0' => 0, '30' => 30] as $value => $limit) {
            $value = (string)$value;
            self::assertSame($limit, $this->review(['claude/daily_limit' => $value])->dailyLimit());
            self::assertSame($value === '' ? null : $limit, Settings::cast($value, 'limit'));
        }
    }

    public function testNoKeySwitchesClaudeOffForEveryShadow(): void
    {
        $own = (new Settings($this->config()))->resolve(['claude/must_agree' => '1']);
        self::assertFalse($this->review(['claude/api_key' => ''])->apply($own)['claude/must_agree']);
    }

    public function testTheFormKeepsOnlyFilledInSettings(): void
    {
        self::assertSame([
            'general/categories' => ['ebay-consoles', 'ebay-apple'],
            'capital/min_cautious_profit' => '5',
            'evidence/grade_risk' => 'A:1,B:2',
            'claude/must_agree' => '0',
            'claude/daily_limit' => '0',
        ], OwnSettings::fromForm([
            'general__categories' => ['ebay-consoles', 'ebay-apple'], 'general__buy_now' => '',
            'capital__min_cautious_profit' => ' 5 ', 'capital__min_roi_percent' => '', 'evidence__grade_risk' => 'A:1,B:2',
            'claude__must_agree' => '0', 'claude__daily_limit' => '0', 'sell__statistic' => 'median',
        ]));
        self::assertSame([], OwnSettings::fromForm([]));
    }

    public function testTheFormRefusesValuesItCannotUse(): void
    {
        foreach (['capital__max_item_percent' => '140', 'capital__min_cautious_profit' => 'ten',
            'evidence__min_comparables' => '2.5', 'evidence__min_grade_confidence' => '70', 'claude__daily_limit' => '-1',
            'evidence__grade_risk' => 'A=3', 'general__buy_now' => 'maybe'] as $field => $value) {
            try {
                OwnSettings::fromForm([$field => $value]);
                self::fail("Accepted $field = $value");
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testOwnSettingsInWords(): void
    {
        self::assertSame('All main settings', OwnSettings::describe([]));
        self::assertSame('Categories: ebay-consoles; Buy It Now: No; Min Cautious Profit: 5', OwnSettings::describe([
            'capital/min_cautious_profit' => '5', 'general/buy_now' => '0', 'general/categories' => ['ebay-consoles'],
        ]));
        self::assertSame('A:3, B:5', OwnSettings::value('evidence/grade_risk', 'A:3,B:5'));
        self::assertSame('All', OwnSettings::value('general/categories', null));
    }
}
