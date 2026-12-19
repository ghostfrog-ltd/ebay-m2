<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

/** What to paste into YouTube when uploading. Pure, for tests. */
final class UploadPack
{
    private const DESCRIPTION_LIMIT = 5000;
    private const TAGS_LIMIT = 500;

    /** The description with every source under it, as the plan's accuracy rule asks. */
    public static function description(array $episode, string $footer): string
    {
        $parts = [trim((string)($episode['script_notes']['description'] ?? ''))];
        $sources = [];
        foreach ($episode['sources'] as $source) {
            if ($source['url'] !== '') {
                $sources[$source['url']] ??= '- ' . ($source['title'] ?: $source['url']) . ': ' . $source['url'];
            }
        }
        if ($sources !== []) {
            $parts[] = "Sources:\n" . implode("\n", $sources);
        }
        $parts[] = trim($footer);
        // YouTube refuses angle brackets in a description.
        return mb_substr(str_replace(['<', '>'], '', implode("\n\n", array_filter($parts))), 0, self::DESCRIPTION_LIMIT);
    }

    /** As many of the tags as YouTube's 500 characters allow. */
    public static function tags(array $tags): string
    {
        $line = '';
        foreach ($tags as $tag) {
            $next = $line === '' ? trim((string)$tag) : $line . ', ' . trim((string)$tag);
            if (mb_strlen($next) > self::TAGS_LIMIT) {
                break;
            }
            $line = $next;
        }
        return $line;
    }
}
