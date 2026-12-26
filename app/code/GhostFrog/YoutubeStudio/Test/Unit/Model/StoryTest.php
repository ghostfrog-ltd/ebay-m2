<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\Youtube\Model\Ideas\Reports;
use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\Writing\Lines;
use GhostFrog\YoutubeStudio\Model\Writing\Sentences;
use GhostFrog\YoutubeStudio\Model\Writing\ShotList;
use GhostFrog\YoutubeStudio\Model\Writing\StoryPrompt;
use GhostFrog\YoutubeStudio\Model\Writing\StoryShots;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\TestCase;

class StoryTest extends TestCase
{
    private const SCRIPT = "Keith: I waited there all night, and in the end nobody came. Not one.\n\nMaya: I came.\n\nIt was 3:15 in the morning.";
    private const CAST = [['name' => 'Keith', 'look' => 'Tall', 'voice' => 'bm_lewis'], ['name' => 'Maya', 'look' => 'Short', 'voice' => 'bf_emma']];

    public function testAScriptIsReadByWhoSpeaksAndWrittenBackTheSame(): void
    {
        $lines = Lines::parse(self::SCRIPT);
        self::assertSame(['Keith', 'Maya', 'Narrator'], array_column($lines, 'who'));
        self::assertSame('It was 3:15 in the morning.', $lines[2]['says']);
        self::assertSame($lines, Lines::parse(Lines::write($lines)));
    }

    public function testLinesAreCutWhereAVoicePausesAndNoWordIsLost(): void
    {
        $lines = Lines::parse(self::SCRIPT);
        $pieces = Lines::pieces($lines);
        self::assertSame(['I waited there all night,', 'and in the end nobody came.', 'Not one.', 'I came.', 'It was 3:15 in the morning.'], array_column($pieces, 'text'));
        self::assertSame(implode(' ', array_column($lines, 'says')), implode(' ', array_column($pieces, 'text')));
        self::assertCount(1, Lines::pieces([['who' => 'A', 'says' => 'Well, I never did.']]));
    }

    public function testEveryoneWhoSpeaksHasAVoiceOfTheirOwn(): void
    {
        $cast = Lines::cast([['name' => 'Keith', 'look' => 'Tall', 'voice' => 'robot'], ['name' => 'keith']], Lines::parse(self::SCRIPT));
        self::assertSame(['Keith', 'Maya', 'Narrator'], array_column($cast, 'name'));
        self::assertCount(3, array_unique(array_column($cast, 'voice')));
        self::assertSame('bm_george', Lines::voice($cast, 'NARRATOR', 'x'));
    }

    public function testShotsSayEveryPieceOnceWhateverClaudePlans(): void
    {
        $pieces = Lines::pieces(Lines::parse(self::SCRIPT));
        $plan = static fn(int $first, int $last, array $more = []): array => $more + ['first' => $first, 'last' => $last, 'picture' => "P$first", 'shows' => ['Keith', 'Bob']];
        // Starts late, overlaps, goes over two people's lines, and leaves the end out.
        $shots = StoryShots::build([$plan(0, 0, ['seconds' => 99]), $plan(2, 2), $plan(2, 3), $plan(3, 4)], $pieces, self::CAST, 'bm_george');
        self::assertSame(implode(' ', array_column($pieces, 'text')), implode(' ', array_filter(array_column($shots, 'narration'))));
        self::assertSame([null, 0, 0, 1, 2], array_column($shots, 'take'));
        self::assertSame([null, 'bm_lewis', 'bm_lewis', 'bf_emma', 'bm_george'], array_column($shots, 'voice'));
        self::assertSame([false, false, false, false, true], array_column($shots, 'joined'));
        self::assertSame([true, true, true, true, false], array_map(ShotList::needsImage(...), $shots));
        self::assertSame(8.0, (float)$shots[0]['seconds']);
        self::assertSame(['Keith'], $shots[1]['shows']);
        self::assertSame(['s01', 's02', 's03', 's04', 's05'], array_column($shots, 'id'));
    }

    public function testAPictureCanBeShownAgain(): void
    {
        $pieces = Lines::pieces(Lines::parse(self::SCRIPT));
        $plan = static fn(int $n, int $same): array => ['first' => $n, 'last' => $n, 'picture' => 'P', 'same_as' => $same];
        $shots = StoryShots::build([$plan(1, 0), $plan(2, 2), $plan(3, 1), $plan(4, 3), $plan(5, 9)], $pieces, self::CAST, 'bm_george');
        // Not from itself or from one that does not exist, and always from the shot that has the picture.
        self::assertSame([null, null, 's01', 's01', null], array_column($shots, 'same_as'));
        self::assertSame([false, false, false, true, false], array_column($shots, 'joined'));
        self::assertSame([false, false, true], array_column(StoryShots::build([$plan(1, 0), ['last' => 5] + $plan(2, 0)], array_slice($pieces, 2),
            self::CAST, 'bm_george'), 'joined'));
        $pictures = ['s01' => [['path' => 'a', 'picked' => 1]], 's04' => [['path' => 'b', 'picked' => 1]]];
        self::assertSame('a', ShotList::picked($shots[2], $pictures)['path']);
        self::assertSame('b', ShotList::picked($shots[3], $pictures)['path']);
        self::assertNull(ShotList::picked($shots[1], $pictures));
    }

    public function testAVideosOwnPromptIsKeptOnlyWhenItDiffersFromTheUsualOne(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('usualPrompt')->willReturn("Write well.\nBe funny.");
        $episodes = new Episodes($this->createStub(ResourceConnection::class), $this->createStub(Reports::class), $this->createStub(Styles::class), $config);
        self::assertNull($episodes->ownPrompt('writer_prompt', "Write well.\r\nBe funny. "));
        self::assertNull($episodes->ownPrompt('writer_prompt', ''));
        self::assertSame('Be sad.', $episodes->ownPrompt('writer_prompt', 'Be sad.'));
    }

    public function testThePromptsAreTheMakersAndTheRulesAreAlwaysThere(): void
    {
        $writer = StoryPrompt::writer('Be sad.', '');
        self::assertStringStartsWith('Be sad.', $writer);
        self::assertStringContainsString('wholly original', $writer);
        self::assertStringNotContainsString('The maker likes', $writer);
        self::assertStringEndsWith('Alright, love?', StoryPrompt::writer('Be sad.', ' Alright, love? '));
        $episode = ['working_title' => 'T', 'topic' => '', 'angle' => '', 'kind' => 'voice', 'feedback' => '', 'script' => '', 'cast_list' => []];
        self::assertStringContainsString('one person only', StoryPrompt::script($episode, 60));
        self::assertStringEndsWith("The script:\nKeith: Hello.", StoryPrompt::edit(['kind' => 'story'] + $episode,
            ['people' => [['name' => 'Keith', 'wants' => 'a', 'hides' => 'b', 'talks' => 'c']], 'lines' => [['who' => 'Keith', 'says' => 'Hello.']]], 60));
    }

    /** The maker said it more than once: things happen, and nothing pans over a picture. */
    public function testShotsAreNeverPlannedAsAPanOverAPicture(): void
    {
        self::assertStringStartsWith('Be bold.', StoryPrompt::planner('Be bold.'));
        self::assertStringNotContainsString('over a still', StoryPrompt::planner(''));
        self::assertArrayNotHasKey('move', StoryPrompt::shotSchema()['properties']['shots']['items']['properties']);
        $shots = StoryShots::build([['first' => 1, 'last' => 1, 'picture' => 'P', 'moves' => 'He gets up.']], Lines::pieces(Lines::parse('Keith: Hello there.')), self::CAST, 'bm_george');
        self::assertSame(['still', 'He gets up.'], [$shots[0]['motion'], $shots[0]['moves']]);
    }

    public function testTheScriptIsBrokenIntoAFewScenesNotManyShots(): void
    {
        $piece = ['line' => 0, 'who' => 'Keith', 'text' => implode(' ', array_fill(0, 150, 'word'))];
        self::assertSame(5, StoryPrompt::sceneCount([$piece]));
        self::assertArrayNotHasKey('same_as', StoryPrompt::shotSchema()['properties']['shots']['items']['properties']);
    }

    public function testAScriptWrittenInTheEditorIsSpokenTheSame(): void
    {
        $html = '<p><strong>Keith:</strong> I waited there all night, and in the end nobody came. Not one.</p>' . "\n" . '<p>Maya: I <em>came</em>.</p><p>It was 3:15 in&nbsp;the morning.</p>';
        self::assertSame(Lines::parse(self::SCRIPT), Lines::parse($html));
        self::assertSame(['One.', 'Two & three.'], Sentences::split('<p>One.<br />Two &amp; three.</p>'));
    }

    public function testTheStyleComesFromWhatTheMakerWrote(): void
    {
        $episode = ['working_title' => 'T', 'topic' => '<p>A pub.</p><p>Style: grainy, at night.</p>', 'format' => 'short', 'cast_list' => [], 'feedback' => ''];
        self::assertStringContainsString("A pub.\n\nStyle: grainy, at night.", StoryPrompt::shots($episode, Lines::pieces(Lines::parse(self::SCRIPT))));
        self::assertArrayHasKey('style', StoryPrompt::shotSchema()['properties']);
    }
}
