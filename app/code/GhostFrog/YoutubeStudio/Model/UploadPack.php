<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

/** What to paste into YouTube when uploading. Pure, for tests. */
final class UploadPack
{
    public const TITLE_LIMIT = 100;
    private const DESCRIPTION_LIMIT = 5000;
    private const TAGS_LIMIT = 500;

    /** What was typed on the Upload tab, or the description with every source under it, as the plan's accuracy rule asks. */
    public static function description(array $episode, string $footer): string
    {
        $own = (string)($episode['script_notes']['upload']['description'] ?? '');
        if ($own !== '') {
            return $own;
        }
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
        return self::clean(implode("\n\n", array_filter($parts)), self::DESCRIPTION_LIMIT);
    }

    /** What was typed, to keep in the notes. Emptied or left alone, it goes on following the script. */
    public static function typed(array $episode, array $data, string $footer): array
    {
        $notes = array_diff_key($episode['script_notes'], ['upload' => 1]);
        $made = ['description' => self::description(['script_notes' => $notes] + $episode, $footer), 'tags' => self::tags($notes['tags'] ?? [])];
        $own = [];
        foreach (['description' => self::DESCRIPTION_LIMIT, 'tags' => self::TAGS_LIMIT] as $field => $limit) {
            $value = isset($data[$field]) ? self::clean(str_replace("\r\n", "\n", (string)$data[$field]), $limit) : (string)($episode['script_notes']['upload'][$field] ?? '');
            if ($value !== '' && $value !== $made[$field]) {
                $own[$field] = $value;
            }
        }
        return $notes + ($own === [] ? [] : ['upload' => $own]);
    }

    /** YouTube refuses angle brackets. */
    public static function clean(string $text, int $limit): string
    {
        return trim(mb_substr(trim(str_replace(['<', '>'], '', $text)), 0, $limit));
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
