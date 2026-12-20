<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Test\Unit\Model\Api;

use GhostFrog\Youtube\Model\Api\ApiException;
use GhostFrog\Youtube\Model\Api\Client;
use GhostFrog\Youtube\Model\Api\Quota;
use GhostFrog\Youtube\Model\Api\QuotaException;
use GhostFrog\Youtube\Model\Api\Reader;
use GhostFrog\Youtube\Model\Config;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private array $sent = [];
    private array $spent = [];

    private function client(int $status, array $body): Client
    {
        $stack = HandlerStack::create(new MockHandler([new Response($status, [], json_encode($body))]));
        $stack->push(Middleware::history($this->sent));
        $config = $this->createStub(Config::class);
        $config->method('apiKey')->willReturn('secret-key');
        $config->method('region')->willReturn('GB');
        $quota = $this->createStub(Quota::class);
        $quota->method('spend')->willReturnCallback(function (string $bucket): void {
            $this->spent[] = $bucket;
        });
        return new Client($config, $quota, new Guzzle(['handler' => $stack]));
    }

    public function testVideosAreReadAndTheKeyStaysOutOfTheUrl(): void
    {
        $videos = $this->client(200, ['items' => [[
            'id' => 'abc', 'snippet' => ['title' => 'A title', 'publishedAt' => '2026-12-01T10:00:00Z',
                'channelId' => 'UC1', 'categoryId' => '27', 'defaultLanguage' => 'fr', 'defaultAudioLanguage' => 'en-GB'],
            'contentDetails' => ['duration' => 'PT1M30S'], 'statistics' => ['viewCount' => '1200', 'likeCount' => '30'],
            'player' => ['embedWidth' => '607', 'embedHeight' => '1080'],
        ]]])->videos(['abc', 'gone']);
        self::assertSame(['abc'], array_keys($videos));
        self::assertSame(['yt_video_id' => 'abc', 'title' => 'A title', 'yt_channel_id' => 'UC1',
            'category' => 27, 'language' => 'en-GB', 'published_at' => '2026-12-01 10:00:00',
            'duration_seconds' => 90, 'is_short' => 1, 'views' => 1200, 'likes' => 30, 'comments' => null], $videos['abc']);
        $request = $this->sent[0]['request'];
        self::assertStringNotContainsString('secret-key', (string)$request->getUri());
        self::assertSame('secret-key', $request->getHeaderLine('X-Goog-Api-Key'));
        self::assertSame([Quota::UNITS], $this->spent);
    }

    public function testPopularSearchUsesItsOwnQuotaAndAsksForTheMostViewed(): void
    {
        $ids = $this->client(200, ['items' => [['id' => ['videoId' => 'A']], ['id' => ['videoId' => 'A']],
            ['id' => ['videoId' => 'B']]]])->popular(28, 7);
        self::assertSame(['A', 'B'], $ids);
        self::assertSame([Quota::SEARCH], $this->spent);
        parse_str($this->sent[0]['request']->getUri()->getQuery(), $query);
        self::assertSame(['viewCount', 'medium', '28'],
            [$query['order'], $query['videoDuration'], $query['videoCategoryId']]);
        // Words would leave out whatever does not use them.
        self::assertArrayNotHasKey('q', $query);
        self::assertEqualsWithDelta(time() - 7 * 86400, strtotime($query['publishedAfter']), 5);
    }

    public function testWithoutACategoryAllOfYoutubeIsSearched(): void
    {
        $this->client(200, [])->popular(null, 30);
        self::assertStringNotContainsString('videoCategoryId', $this->sent[0]['request']->getUri()->getQuery());
    }

    public function testQuotaErrorsAreTheirOwnKind(): void
    {
        $this->expectException(QuotaException::class);
        $this->client(403, ['error' => ['message' => 'Over <a>quota</a>', 'errors' => [['reason' => 'quotaExceeded']]]])
            ->videos(['a']);
    }

    public function testOtherErrorsSayWhy(): void
    {
        try {
            $this->client(400, ['error' => ['message' => 'API key not valid.', 'errors' => [['reason' => 'badRequest']]]])
                ->videos(['a']);
            self::fail('No exception.');
        } catch (ApiException $error) {
            self::assertNotInstanceOf(QuotaException::class, $error);
            self::assertSame('YouTube API error 400: API key not valid.', $error->getMessage());
        }
    }

    public function testChannelWithoutUploadsIsEmpty(): void
    {
        self::assertSame(['videos' => [], 'next' => null], $this->client(404, ['error' => ['message' => 'x',
            'errors' => [['reason' => 'playlistNotFound']]]])->uploads('UUx'));
    }

    public function testShortsAreToldByLengthAndShape(): void
    {
        self::assertSame(1, Reader::isShort(170, 600, 1080));
        self::assertSame(1, Reader::isShort(59, 1080, 1080));
        self::assertSame(0, Reader::isShort(45, 1080, 607));
        self::assertSame(0, Reader::isShort(240, 600, 1080));
        self::assertSame(1, Reader::isShort(45, null, null));
        self::assertSame(0, Reader::isShort(90, null, null));
        self::assertNull(Reader::isShort(0, 600, 1080));
        self::assertSame(93784, Reader::seconds('P1DT2H3M4S'));
        self::assertNull(Reader::seconds(''));
    }

    public function testHiddenSubscribersStayUnknown(): void
    {
        $channel = Reader::channel(['id' => 'UC1', 'snippet' => ['title' => 'T'], 'statistics' =>
            ['hiddenSubscriberCount' => true, 'subscriberCount' => '0', 'videoCount' => '12']]);
        self::assertNull($channel['subscribers']);
        self::assertSame(12, $channel['videos']);
    }

    public function testQuotaDayIsPacific(): void
    {
        self::assertSame('2026-12-18', Quota::day(strtotime('2026-12-19 07:59:00 UTC')));
        self::assertSame('2026-12-19', Quota::day(strtotime('2026-12-19 08:01:00 UTC')));
    }
}
