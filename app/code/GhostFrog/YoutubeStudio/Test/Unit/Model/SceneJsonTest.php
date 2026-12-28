<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Writing\SceneJson;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SceneJsonTest extends TestCase
{
    private const SCRIPT = "<p>Keith: I got there about eight. I didn't have anything else on – nothing.</p><p>Dave: Is that good news?</p><p>Keith: It is.</p>";
    private const CAST = [['name' => 'Keith', 'look' => 'a man in a navy jacket', 'voice' => 'bm_lewis']];

    private static function scene(string $said, array $more = []): array
    {
        return $more + ['said' => $said, 'seconds' => 0, 'shows' => ['Keith'], 'happens' => 'He walks in.', 'picture' => 'Keith mid-step'];
    }

    private static function read(array $scenes, array $more = [], string $around = '%s'): array
    {
        return SceneJson::read(sprintf($around, json_encode($more + ['scenes' => $scenes])), self::SCRIPT, self::CAST, 'bm_george');
    }

    public function testScenesAreMadeFromWhatIsPasted(): void
    {
        $made = self::read([
            self::scene('I got there about eight.'),
            self::scene('', ['seconds' => 4, 'shows' => []]),
            // Other quotes and dashes, a name in front, and two people in one scene.
            self::scene("I didn’t have anything else on - nothing\nDave: Is that good news?"),
            self::scene('It is.'),
        ], ['style' => 'Cold light.', 'ending' => ' It was good news. ', 'people' => [['name' => 'Dave', 'look' => 'a barman', 'voice' => 'bm_fable'], ['name' => 'keith']]], "Here you go:\n```json\n%s\n```\nAnything else?");
        self::assertSame(['s01', 's02', 's03', 's04', 's05'], array_column($made['shots'], 'id'));
        self::assertSame(['I got there about eight.', '', "I didn't have anything else on – nothing.", 'Is that good news?', 'It is.'], array_column($made['shots'], 'narration'));
        self::assertSame([false, false, false, true, false], array_column($made['shots'], 'joined'));
        self::assertSame(['Keith', '', 'Keith', 'Dave', 'Keith'], array_column($made['shots'], 'who'));
        // One line cut in two is still spoken in one go.
        self::assertSame([0, null, 0, 1, 2], array_column($made['shots'], 'take'));
        self::assertSame(['He walks in.', 'Keith mid-step', 4.0], [$made['shots'][0]['moves'], $made['shots'][0]['image_prompt'], $made['shots'][1]['seconds']]);
        self::assertSame(['Cold light.', 'It was good news.'], [$made['style'], $made['ending']]);
        self::assertSame(['Dave' => 'a barman', 'keith' => 'a man in a navy jacket'], array_column($made['cast'], 'look', 'name'));
        self::assertSame('bm_lewis', $made['shots'][0]['voice']);
    }

    /** @dataProvider wrong */
    public function testWhatIsWrongIsSaidPlainly(string $pasted, string $says): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($says);
        SceneJson::read($pasted, self::SCRIPT, self::CAST, 'bm_george');
    }

    public static function wrong(): array
    {
        $json = static fn(array ...$scenes): string => json_encode(['scenes' => $scenes]);
        return [
            'nothing' => [' ', 'Paste Claude'],
            'words' => ['Sure, here are the scenes', 'not JSON'],
            'cut off' => ['{"scenes": [{"said": "I got"}', 'The JSON is broken'],
            'another layout' => ['{"shots": []}', 'There are no scenes'],
            'a word changed' => [$json(self::scene('I got there about nine.')), 'Scene 1 does not match the script'],
            'a sentence skipped' => [$json(self::scene('I got there about eight.'), self::scene('Is that good news?')), 'Scene 2 does not match'],
            'the end missing' => [$json(self::scene('I got there about eight.')), 'The end of the script is missing'],
            'no picture' => [$json(self::scene('I got there about eight.', ['picture' => ' '])), 'Scene 1 does not say what its picture shows'],
        ];
    }

    public function testClaudeIsGivenTheScriptAndWhatItIsAbout(): void
    {
        $text = SceneJson::script(['working_title' => 'T', 'topic' => '<p>A pub.</p><p>Style: grainy.</p>', 'script' => self::SCRIPT, 'cast_list' => self::CAST], true);
        self::assertStringContainsString("What it is about:\nA pub.\n\nStyle: grainy.", $text);
        self::assertStringContainsString('- Keith: a man in a navy jacket. Voice: bm_lewis', $text);
        self::assertStringEndsWith("Here is your script:\n\nKeith: I got there about eight. I didn't have anything else on – nothing.\n\nDave: Is that good news?\n\nKeith: It is.", $text);
    }
}
