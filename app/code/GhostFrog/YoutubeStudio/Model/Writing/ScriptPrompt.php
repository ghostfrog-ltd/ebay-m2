<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use GhostFrog\YoutubeStudio\Model\Workflow;

/** What Claude is asked for a script, and the check on its sources. Pure, for tests. */
final class ScriptPrompt
{
    public const SYSTEM = <<<'TXT'
You write narration for a faceless, animated, explainer-style YouTube channel run by one person in the UK. A
British narrator reads exactly what you write over simple 2D animation: diagrams, illustrated stills, charts.

Shape:
1. Hook, first sentence or two: a surprising, true claim or a question the viewer now has to see answered. No
   greeting, no "in this video", no channel name.
2. Setup: just enough to follow the rest.
3. Three beats, one idea each, every one building on the last. Explain with a picture you could draw.
4. One proof moment: a concrete, checked fact, number or short quote from a real source, said to be so.
5. Payoff: a line that answers the hook. Do not ask for likes or subscriptions.

Write for the ear: short sentences, everyday words, contractions, one thought at a time. Say numbers the way
people do. British spelling. Narration only: no stage directions, headings, emojis or brackets. Separate beats
with a blank line. Never pad to reach the length.

Accuracy comes first. If the piece is factual, search the web before writing and check every factual claim.
List each one in claims, in the words the narration uses, with the page that supports it; use the exact address of
a page you found, and the original rather than a copy of it. Prefer makers, museums, textbooks, standards, official bodies and respected publications over forums
and content farms. Drop a claim you cannot support, or say in the narration that it is uncertain. Never invent a
source, quote or figure. Give no health, legal or money advice, and include a plain warning where copying something
shown could hurt someone.

If the piece is a story, make it wholly original: no existing characters, plots or real people. Claims is then only
for real places or history it mentions, and may be empty.

Write original material. Do not follow another video's script or structure.

Also give: three honest title options of at most 70 characters; a two to four sentence description for YouTube; up to
12 tags; at most four words for the thumbnail; and in notes anything the maker should double-check or decide.
TXT;

    public static function schema(): array
    {
        return Schema::object([
            'narration' => Schema::text(),
            'claims' => Schema::list(Schema::object(['claim' => Schema::text(), 'source_title' => Schema::text(),
                'source_url' => Schema::text()])),
            'titles' => Schema::list(Schema::text()),
            'description' => Schema::text(),
            'tags' => Schema::list(Schema::text()),
            'thumbnail_text' => Schema::text(),
            'notes' => Schema::text(),
        ]);
    }

    public static function question(array $episode, int $words, string $voice): string
    {
        $lines = [
            'Working title: ' . $episode['working_title'],
            'Topic: ' . (Plain::text($episode['topic']) ?: 'as the title says'),
            'Our angle: ' . ($episode['angle'] ?: 'yours to choose'),
            'Area: ' . ($episode['niche'] ?? 'none') . (($episode['niche_brief'] ?? '') === '' ? '' : ' - ' . $episode['niche_brief']),
            'Narrator: ' . $voice,
            $episode['format'] === Workflow::SHORT
                ? "Format: a YouTube Short. About $words words, at most " . (int)round($words * 1.1) . '. Get to the point at once.'
                : "Format: a long-form video. About $words words, between " . (int)round($words * .9) . ' and '
                    . (int)round($words * 1.1) . '.',
        ];
        if (trim((string)$episode['feedback']) !== '' && trim((string)$episode['script']) !== '') {
            $lines[] = "\nThis is the previous draft:\n" . Plain::text($episode['script']);
            $lines[] = "\nRewrite it to fix this, keeping what works:\n" . $episode['feedback'];
        }
        return implode("\n", $lines);
    }

    /**
     * Marks each source by whether the searches really returned that page, so an address Claude made up or
     * remembered stands out.
     *
     * @param array<string, string> $found URL => title.
     * @return list<array{claim: string, title: string, url: string, found: bool}>
     */
    public static function sources(array $claims, array $found): array
    {
        $known = array_flip(array_map([self::class, 'address'], array_keys($found)));
        $sources = [];
        foreach ($claims as $claim) {
            $url = trim((string)($claim['source_url'] ?? ''));
            $sources[] = [
                'claim' => trim((string)($claim['claim'] ?? '')), 'title' => trim((string)($claim['source_title'] ?? '')),
                'url' => preg_match('~^https?://~i', $url) ? $url : '', 'found' => $url !== '' && isset($known[self::address($url)]),
            ];
        }
        return $sources;
    }

    /** An address without the parts that vary between links to the same page. */
    private static function address(string $url): string
    {
        $parts = parse_url(trim($url));
        return strtolower(preg_replace('/^www\./', '', $parts['host'] ?? '')) . rtrim($parts['path'] ?? '', '/')
            . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }
}
