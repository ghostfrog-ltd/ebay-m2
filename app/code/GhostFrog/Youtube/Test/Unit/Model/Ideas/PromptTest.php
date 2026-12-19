<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Test\Unit\Model\Ideas;

use GhostFrog\Youtube\Model\Claude\Client;
use GhostFrog\Youtube\Model\Claude\Spend;
use GhostFrog\Youtube\Model\Ideas\Prompt;
use PHPUnit\Framework\TestCase;

final class PromptTest extends TestCase
{
    public function testOnlyEvidenceWeSentIsKept(): void
    {
        $clean = Prompt::clean([
            'verdict' => 'v', 'topics' => [['topic' => 't', 'why_it_works' => 'w', 'video_ids' => ['a', 'made-up']]],
            'ideas' => [['working_title' => 'One', 'evidence' => ['b', 'b', 'made-up']], ['working_title' => ' ', 'evidence' => []],
                ...array_fill(0, 6, ['working_title' => 'More', 'evidence' => ['a']])],
        ], ['a', 'b']);
        self::assertSame(['a'], $clean['topics'][0]['video_ids']);
        self::assertCount(5, $clean['ideas']);
        self::assertSame('One', $clean['ideas'][0]['working_title']);
        self::assertSame(['b'], $clean['ideas'][0]['evidence']);
    }

    public function testQuestionCarriesTheScores(): void
    {
        $video = ['yt_video_id' => 'a', 'title' => 'T', 'is_short' => '0', 'views' => '900', 'outlier_score' => '4.50',
            'velocity_48h' => null, 'subscribers' => null, 'published_at' => '2026-12-01 10:00:00'];
        $question = Prompt::question(['name' => 'Machines', 'brief' => ''], [$video], [], 90);
        self::assertStringContainsString('{"id":"a","title":"T","format":"long","views":900,"times_usual":4.5,'
            . '"views_per_hour":null,"channel_subscribers":null,"published":"2026-12-01"}', $question);
    }

    /** Structured output needs every property required and no extras, at every level. */
    public function testSchemaIsStrict(): void
    {
        $check = static function (array $node) use (&$check): void {
            if (($node['type'] ?? '') === 'object') {
                self::assertFalse($node['additionalProperties']);
                self::assertSame(array_keys($node['properties']), $node['required']);
                array_map($check, $node['properties']);
            } elseif (($node['type'] ?? '') === 'array') {
                $check($node['items']);
            }
        };
        $check(Prompt::schema());
    }

    public function testCostAndCreditErrors(): void
    {
        self::assertSame(0.16, Spend::cost('claude-opus-5-5', 10000, 5000, 2));
        self::assertSame(0.35, Spend::cost('something-new', 10000, 5000, 0));
        self::assertSame(0.0252, Spend::cost('claude-opus-5-5', 11000, 0, 0, 6000, 4000), '6000 read, 4000 written, 1000 neither');
        self::assertTrue(Client::noCredit(400, 'Your credit balance is too low'));
        self::assertTrue(Client::noCredit(429, 'You have reached your spend limit'));
        self::assertFalse(Client::noCredit(429, 'Too many requests'));
    }
}
