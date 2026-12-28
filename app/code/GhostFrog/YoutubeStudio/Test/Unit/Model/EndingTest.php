<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Rendering\Ending;
use PHPUnit\Framework\TestCase;

class EndingTest extends TestCase
{
    public function testWhatIsTypedIsTidiedUp(): void
    {
        self::assertSame(['text' => "Keith took a parcel.\n\nThe end.", 'seconds' => null], Ending::typed("  Keith   took a parcel. \r\n\r\n\r\n\r\nThe end.\n", ''));
        self::assertNull(Ending::typed(" \n ", '5'));
        self::assertSame([2.0, 20.0, 6.5, null], array_map(static fn(string $typed): ?float => ($made = Ending::typed('A', $typed)['seconds']) === null ? null : (float)$made, ['1', '99', '6.5', 'x']));
        self::assertSame(Ending::MOST, mb_strlen(Ending::typed(str_repeat('é', 900))['text']));
        self::assertCount(12, explode("\n", Ending::typed(str_repeat("a\n", 90))['text']));
    }

    public function testItStaysUpForAsLongAsItTakesToRead(): void
    {
        self::assertSame(4.0, (float)Ending::reading('The end.'));
        self::assertSame(5.5, Ending::reading('Keith took a parcel to the wrong house. He never found out what was in it.'));
        self::assertSame(['text' => 'The end.', 'seconds' => 9.0], Ending::shown(['ending' => ['text' => 'The end.', 'seconds' => 9.0]]));
        self::assertNull(Ending::shown(['duck' => 75]));
    }

    public function testAnEndingChangedSinceIsNoticed(): void
    {
        $mixer = ['ending' => ['text' => 'The end.', 'seconds' => null]];
        self::assertTrue(Ending::current($mixer, ['ended' => ['text' => 'The end.', 'seconds' => 4]]));
        self::assertFalse(Ending::current($mixer, []));
        self::assertFalse(Ending::current([], ['ended' => ['text' => 'The end.', 'seconds' => 4]]));
        // Finished before there were endings.
        self::assertTrue(Ending::current([], []));
    }
}
