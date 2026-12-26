<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Writing\Plain;
use GhostFrog\YoutubeStudio\Model\Writing\ScriptPrompt;
use GhostFrog\YoutubeStudio\Model\Writing\Sentences;
use GhostFrog\YoutubeStudio\Model\Writing\ShotList;
use GhostFrog\YoutubeStudio\Model\Writing\ShotPrompt;
use PHPUnit\Framework\TestCase;

final class WritingTest extends TestCase
{
    private static function plan(string $type, int $first, int $last, array $more = []): array
    {
        return $more + ['type' => $type, 'first_sentence' => $first, 'last_sentence' => $last, 'screen_text' => '',
            'image_prompt' => '', 'character' => false, 'motion' => 'in', 'focus_x' => 0.5, 'focus_y' => 0.5, 'items' => [],
            'unit' => '', 'layout' => 'row', 'links' => [], 'source' => 0];
    }

    public function testSentences(): void
    {
        self::assertSame(['It weighs 3.5 tonnes.', 'Dr. Smith said "stop."', 'Why?', 'No idea!', 'A last line without an end'],
            Sentences::split("It weighs 3.5 tonnes. Dr. Smith said \"stop.\" Why?\n\nNo idea!\nA last line without an end"));
        self::assertSame([], Sentences::split("  \n "));
        self::assertSame(4, Sentences::words(" one two\nthree  four "));
    }

    public function testEverySentenceIsSpokenOnceInOrderWhateverThePlanSays(): void
    {
        $sentences = ['One.', 'Two.', 'Three.', 'Four.', 'Five.'];
        $cases = [
            'neat' => [self::plan('title', 1, 2), self::plan('title', 3, 5)],
            'gap and overlap' => [self::plan('title', 1, 1), self::plan('title', 3, 4), self::plan('title', 4, 4)],
            'out of order' => [self::plan('title', 4, 5), self::plan('title', 1, 3)],
            'past the end' => [self::plan('title', 1, 99), self::plan('title', 6, 7)],
            'stops short' => [self::plan('title', 1, 2)],
        ];
        foreach ($cases as $name => $plan) {
            $shots = ShotList::build($plan, $sentences, 0);
            self::assertSame('One. Two. Three. Four. Five.', implode(' ', array_column($shots, 'narration')), $name);
            self::assertSame('s01', $shots[0]['id']);
        }
    }

    public function testAShotThatCannotBeDrawnBecomesOneThatCan(): void
    {
        $box = static fn(string $label, float $value = 0): array => ['label' => $label, 'value' => $value];
        $type = static fn(array $plan, int $sources = 1): string => ShotList::build([$plan], ['A sentence here.'], $sources)[0]['type'];
        self::assertSame('title', $type(self::plan('image', 1, 1)));
        self::assertSame('image', $type(self::plan('bars', 1, 1, ['image_prompt' => 'A frog', 'items' => [$box('a', 1)]])));
        self::assertSame('title', $type(self::plan('bars', 1, 1, ['items' => [$box('a', -1), $box('b', 3)]])));
        self::assertSame('bars', $type(self::plan('bars', 1, 1, ['items' => [$box('a', 1), $box('b', 3)]])));
        self::assertSame('title', $type(self::plan('gears', 1, 1, ['items' => [$box('a', 3), $box('b', 30)]])));
        self::assertSame('gears', $type(self::plan('gears', 1, 1, ['items' => [$box('a', 12), $box('b', 36)]])));
        self::assertSame('source', $type(self::plan('source', 1, 1, ['source' => 0])));
        self::assertSame('title', $type(self::plan('source', 1, 1, ['source' => 1])));
        self::assertSame('title', $type(self::plan('something new', 1, 1)));
    }

    public function testLinksOnlyJoinBoxesThatExist(): void
    {
        $shot = ShotList::build([self::plan('diagram', 1, 1, ['items' => [['label' => 'A', 'value' => 0], ['label' => 'B', 'value' => 0]],
            'links' => [['from' => 0, 'to' => 1, 'label' => 'x'], ['from' => 1, 'to' => 2, 'label' => ''], ['from' => 1, 'to' => 1, 'label' => '']]])],
            ['One.'], 0)[0];
        self::assertSame([['from' => 0, 'to' => 1, 'label' => 'x']], $shot['links']);
    }

    public function testMadeUpSourcesStandOut(): void
    {
        $sources = ScriptPrompt::sources([
            ['claim' => 'a', 'source_title' => 'Museum', 'source_url' => 'http://museum.test/page/'],
            ['claim' => 'b', 'source_title' => 'Invented', 'source_url' => 'https://invented.test/x'],
            ['claim' => 'c', 'source_title' => 'Bad', 'source_url' => 'javascript:alert(1)'],
        ], ['https://www.museum.test/page' => 'Museum']);
        self::assertSame([true, false, false], array_column($sources, 'found'));
        self::assertSame('', $sources[2]['url']);
    }

    public function testARewriteSendsTheOldDraftAndWhatToChange(): void
    {
        $episode = ['working_title' => 'T', 'topic' => '', 'angle' => '', 'format' => 'short', 'feedback' => 'Shorter hook',
            'script' => 'Old words.', 'niche' => null];
        $question = ScriptPrompt::question($episode, 130, 'calm');
        self::assertStringContainsString("Old words.", $question);
        self::assertStringContainsString('Shorter hook', $question);
        self::assertStringContainsString('About 130 words, at most 143', $question);
        self::assertStringNotContainsString('previous draft', ScriptPrompt::question(['feedback' => null] + $episode, 130, 'calm'));
    }

    public function testSchemasAreStrict(): void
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
        $check(ScriptPrompt::schema());
        $check(ShotPrompt::schema());
        $check(ShotPrompt::schema(true));
    }

    public function testStickMenAreActedOutAndNeverDrawnAsPictures(): void
    {
        $person = static fn(string $action, string $says = ''): array =>
            ['action' => $action, 'mood' => 'happy', 'holds' => 'book', 'says' => $says];
        $shot = static fn(array $plan): array => ShotList::build([$plan], ['A sentence here.'], 0, true)[0];
        $made = $shot(self::plan('people', 1, 1, ['setting' => 'street', 'people' => [$person('walk', ' Hi '), $person('moonwalk'),
            $person('sit'), $person('jump')]]));
        self::assertSame('people', $made['type']);
        self::assertSame('street', $made['setting']);
        // An unknown action stands still, and there is only room for three.
        self::assertSame(['walk', 'stand', 'sit'], array_column($made['people'], 'action'));
        self::assertSame('Hi', $made['people'][0]['says']);
        self::assertFalse(ShotList::needsImage($made));

        self::assertSame('title', $shot(self::plan('people', 1, 1))['type']);
        self::assertSame('title', $shot(self::plan('image', 1, 1, ['image_prompt' => 'A frog']))['type']);
        self::assertSame('people', $shot(self::plan('bars', 1, 1, ['people' => [$person('think')]]))['type']);
        // And the other styles have no stick men.
        self::assertSame('title', ShotList::build([self::plan('people', 1, 1, ['people' => [$person('walk')]])], ['One.'], 0)[0]['type']);
    }

    public function testClaudeIsOnlyOfferedWhatTheStyleCanShow(): void
    {
        foreach ([false, true] as $stickmen) {
            self::assertDoesNotMatchRegularExpression('/\{\w+\}/', ShotPrompt::system($stickmen));
            foreach ($stickmen ? ShotPrompt::STICKMEN_TYPES : ShotPrompt::TYPES as $type) {
                self::assertStringContainsString("- $type: ", ShotPrompt::system($stickmen));
            }
        }
        self::assertStringNotContainsString('image_prompt', ShotPrompt::system(true));
        self::assertStringNotContainsString('stick men', ShotPrompt::system());
    }

    /** The renderer stops on an action it does not know. */
    public function testTheRendererKnowsEveryAction(): void
    {
        $code = (string)file_get_contents(dirname(__DIR__, 3) . '/renderer/ghostfrog_renderer/stickmen.py');
        foreach (['ACTIONS' => ShotPrompt::ACTIONS, 'MOODS' => ShotPrompt::MOODS, 'HOLDS' => ShotPrompt::HOLDS,
            'SETTINGS' => ShotPrompt::SETTINGS] as $name => $known) {
            self::assertSame(1, preg_match("/^$name = \\((.+)\\)$/m", $code, $found), $name);
            self::assertSame($known, json_decode('[' . $found[1] . ']'), $name);
        }
    }

    public function testClaudeGetsTheWordsOfTheTopicWithoutItsFormatting(): void
    {
        self::assertSame("Keith waits.\nA < B, not C.", Plain::text("Keith waits.\r\nA < B, not C.\n"));
        self::assertSame("Keith & Dave wait in a pub.\n\n- A bike\n- A parcel\n\nThe end", Plain::text(
            "<p><strong>Keith</strong> &amp; Dave\nwait in&nbsp;a pub.</p>\n<ul>\n<li>A bike</li>\n<li>A parcel</li>\n</ul>\n<p>The end</p>"));
        $usual = "Make one scene.\n\nPeople:\n- They walk.\n- They turn.";
        self::assertSame($usual, Plain::text("<p>Make one scene.</p>\n<p>People:<br>- They walk.<br>- They turn.</p>"), 'The usual instructions, opened in the editor and left alone.');
        self::assertSame('', Plain::text(null));
    }
}
