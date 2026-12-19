<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Test\Unit\Model\Metrics;

use GhostFrog\Youtube\Model\Metrics\NicheReport;
use GhostFrog\Youtube\Model\Metrics\Topics;
use PHPUnit\Framework\TestCase;

final class NicheTest extends TestCase
{
    private static function video(int $channel, string $title, ?float $score, ?int $subscribers = 5000): array
    {
        return ['channel_id' => $channel, 'title' => $title, 'outlier_score' => $score, 'subscribers' => $subscribers,
            'yt_video_id' => 'x', 'channel' => 'c'];
    }

    public function testWordsDropFillerAndPlurals(): void
    {
        self::assertSame(['motorcycle', 'gearbox'], Topics::words('How Motorcycle Gearboxs ACTUALLY Work!'));
        self::assertSame(['joy', 'con', 'drift'], Topics::words('Why Joy-Con Drift? (2026)'));
    }

    public function testSameTopicNeedsTwoWordsInCommon(): void
    {
        self::assertTrue(Topics::same(['motorcycle', 'gearbox', 'cutaway'], ['gearbox', 'motorcycle']));
        self::assertFalse(Topics::same(['motorcycle', 'gearbox'], ['motorcycle', 'clutch']));
        self::assertTrue(Topics::same(['wankel'], ['wankel', 'engine']));
        self::assertFalse(Topics::same([], ['wankel']));
    }

    public function testOpenTopicsCountMoreThanCoveredOnes(): void
    {
        $row = NicheReport::measure([
            self::video(1, 'Desmo valve cutaway', 6.0),
            self::video(1, 'Desmo valve cutaway again', 1.5),
            self::video(2, 'Turbocharger lag animation', 4.0),
            self::video(3, 'Turbocharger lag fixed', 1.2, 400000),
            self::video(4, 'Turbocharger lag tested', 0.4),
        ], 3.0, 50000);
        // The desmo hit has nobody else on it (its own channel does not count), the turbo one has one other.
        self::assertSame(1.5, $row['score']);
        self::assertSame(2, $row['outliers']);
        self::assertSame(2, $row['outlier_channels']);
        self::assertSame(0.5, $row['covered']);
        self::assertSame(50.0, $row['rate']);
        self::assertSame(6.0, $row['top'][0]['outlier_score']);
    }

    public function testBigChannelsAndHiddenCountsAreNotSmallOutliers(): void
    {
        $row = NicheReport::measure([self::video(1, 'A b hit', 9.0, 60000), self::video(2, 'Another hit', 9.0, null)], 3.0, 50000);
        self::assertSame(0, $row['outliers']);
        self::assertNull($row['rate']);
        self::assertSame(0.0, $row['score']);
    }
}
