<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Api;

use DateInterval;
use Throwable;

/** Turns API items into our rows. Pure, for tests. */
final class Reader
{
    /** YouTube's Shorts limit is three minutes; the API length can be a second out. */
    private const SHORT_SECONDS = 181;

    public static function channel(array $item): array
    {
        $stats = $item['statistics'] ?? [];
        return [
            'yt_channel_id' => (string)($item['id'] ?? ''),
            'title' => mb_substr((string)($item['snippet']['title'] ?? ''), 0, 255),
            'subscribers' => ($stats['hiddenSubscriberCount'] ?? false) ? null : self::count($stats, 'subscriberCount'),
            'videos' => (int)($stats['videoCount'] ?? 0),
            'uploads_playlist_id' => $item['contentDetails']['relatedPlaylists']['uploads'] ?? null,
        ];
    }

    public static function video(array $item): array
    {
        $seconds = self::seconds((string)($item['contentDetails']['duration'] ?? ''));
        $stats = $item['statistics'] ?? [];
        return [
            'yt_video_id' => (string)($item['id'] ?? ''),
            'title' => mb_substr((string)($item['snippet']['title'] ?? ''), 0, 255),
            'yt_channel_id' => (string)($item['snippet']['channelId'] ?? ''),
            'category' => self::count($item['snippet'] ?? [], 'categoryId'),
            'language' => (string)($item['snippet']['defaultAudioLanguage'] ?? $item['snippet']['defaultLanguage'] ?? ''),
            'published_at' => self::time((string)($item['snippet']['publishedAt'] ?? '')),
            'duration_seconds' => $seconds,
            'is_short' => self::isShort($seconds, self::count($item['player'] ?? [], 'embedWidth'),
                self::count($item['player'] ?? [], 'embedHeight')),
            'views' => self::count($stats, 'viewCount'),
            'likes' => self::count($stats, 'likeCount'),
            'comments' => self::count($stats, 'commentCount'),
        ];
    }

    /** 1 for a Short, 0 for long-form, null for live streams and unknown lengths. */
    public static function isShort(?int $seconds, ?int $width, ?int $height): ?int
    {
        if ($seconds === null || $seconds === 0) {
            return null;
        }
        if ($seconds > self::SHORT_SECONDS) {
            return 0;
        }
        // Without a known shape, up to a minute is nearly always a Short and longer nearly always is not.
        return (int)($width && $height ? $height >= $width : $seconds <= 60);
    }

    public static function seconds(string $duration): ?int
    {
        try {
            $interval = new DateInterval($duration);
        } catch (Throwable) {
            return null;
        }
        return $interval->d * 86400 + $interval->h * 3600 + $interval->i * 60 + $interval->s;
    }

    public static function time(string $iso): ?string
    {
        $time = strtotime($iso);
        return $time === false ? null : gmdate('Y-m-d H:i:s', $time);
    }

    private static function count(array $values, string $key): ?int
    {
        return isset($values[$key]) && is_numeric($values[$key]) ? (int)$values[$key] : null;
    }
}
