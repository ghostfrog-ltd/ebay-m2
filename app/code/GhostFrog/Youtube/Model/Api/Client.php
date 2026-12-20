<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Api;

use GhostFrog\Youtube\Model\Config;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Exception\GuzzleException;

/**
 * The few YouTube Data API v3 calls we need, with an API key. Searching is scarce, so it is only for finding
 * popular videos; known channels are followed through their uploads playlist at one unit a call.
 */
class Client
{
    public const BATCH = 50;
    private const URL = 'https://www.googleapis.com/youtube/v3/';

    public function __construct(
        private readonly Config $config,
        private readonly Quota $quota,
        private readonly ?Guzzle $http = null
    ) {
    }

    /**
     * @param string[] $ids Up to 50 YouTube channel IDs.
     * @return array<string, array> Keyed by YouTube channel ID. Missing ones are gone.
     */
    public function channels(array $ids): array
    {
        return $this->channelRows(['id' => implode(',', array_slice($ids, 0, self::BATCH))]);
    }

    public function channelByHandle(string $handle): ?array
    {
        return array_values($this->channelRows(['forHandle' => '@' . ltrim($handle, '@')]))[0] ?? null;
    }

    /**
     * A page of a channel's uploads, newest first.
     *
     * @return array{videos: array<string, string>, next: ?string} YouTube video ID => published at (UTC).
     */
    public function uploads(string $playlistId, ?string $page = null): array
    {
        try {
            $data = $this->get('playlistItems', ['part' => 'contentDetails', 'playlistId' => $playlistId,
                'maxResults' => self::BATCH] + ($page === null ? [] : ['pageToken' => $page]));
        } catch (ApiException $error) {
            // A channel with no public uploads has no playlist.
            if ($error->reason === 'playlistNotFound') {
                return ['videos' => [], 'next' => null];
            }
            throw $error;
        }
        $videos = [];
        foreach ($data['items'] ?? [] as $item) {
            $published = Reader::time((string)($item['contentDetails']['videoPublishedAt'] ?? ''));
            if ($published !== null) {
                $videos[(string)$item['contentDetails']['videoId']] = $published;
            }
        }
        return ['videos' => $videos, 'next' => $data['nextPageToken'] ?? null];
    }

    /**
     * @param string[] $ids Up to 50 YouTube video IDs.
     * @return array<string, array> Keyed by YouTube video ID. Missing ones are deleted or private.
     */
    public function videos(array $ids): array
    {
        $rows = [];
        // The player's size, only sent when a size is asked for, is how a Short's upright shape shows.
        $data = $this->get('videos', ['part' => 'snippet,contentDetails,statistics,player', 'maxHeight' => 1080,
            'maxWidth' => 1080, 'id' => implode(',', array_slice($ids, 0, self::BATCH)), 'maxResults' => self::BATCH]);
        foreach ($data['items'] ?? [] as $item) {
            $row = Reader::video($item);
            $rows[$row['yt_video_id']] = $row;
        }
        return $rows;
    }

    /**
     * @param int|null $category A YouTube video category, or null for all of them.
     * @return string[] YouTube IDs of the last few days' most viewed videos of 4 to 20 minutes, the most viewed first.
     */
    public function popular(?int $category, int $days): array
    {
        $data = $this->get('search', ['part' => 'snippet', 'type' => 'video', 'order' => 'viewCount',
            'publishedAfter' => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400), 'videoDuration' => 'medium',
            'maxResults' => self::BATCH, 'relevanceLanguage' => 'en', 'regionCode' => $this->config->region()]
            + ($category === null ? [] : ['videoCategoryId' => $category]), Quota::SEARCH);
        return array_values(array_unique(array_filter(array_map(
            static fn(array $item): string => (string)($item['id']['videoId'] ?? ''), $data['items'] ?? []))));
    }

    private function channelRows(array $filter): array
    {
        $rows = [];
        $data = $this->get('channels', ['part' => 'snippet,statistics,contentDetails',
            'maxResults' => self::BATCH] + $filter);
        foreach ($data['items'] ?? [] as $item) {
            $row = Reader::channel($item);
            $rows[$row['yt_channel_id']] = $row;
        }
        return $rows;
    }

    private function get(string $method, array $query, string $bucket = Quota::UNITS): array
    {
        $this->quota->spend($bucket);
        try {
            // The key goes in a header so it never ends up in a logged URL.
            $response = ($this->http ?? new Guzzle())->get(self::URL . $method, [
                'query' => $query, 'headers' => ['X-Goog-Api-Key' => $this->config->apiKey()],
                'timeout' => 30, 'connect_timeout' => 10, 'http_errors' => false,
            ]);
        } catch (GuzzleException $error) {
            throw new ApiException('YouTube could not be reached: ' . $error->getMessage(), 'network', 0, $error);
        }
        $data = json_decode((string)$response->getBody(), true);
        $status = $response->getStatusCode();
        if ($status === 200 && is_array($data)) {
            return $data;
        }
        $reason = (string)($data['error']['errors'][0]['reason'] ?? '');
        $message = sprintf('YouTube API error %d: %s', $status,
            strip_tags((string)($data['error']['message'] ?? 'no details')));
        throw in_array($reason, ['quotaExceeded', 'dailyLimitExceeded', 'rateLimitExceeded'], true)
            ? new QuotaException($message, $reason, $status) : new ApiException($message, $reason, $status);
    }
}
