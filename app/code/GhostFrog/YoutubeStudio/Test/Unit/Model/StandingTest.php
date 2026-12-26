<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Test\Unit\Model;

use GhostFrog\YoutubeStudio\Model\Rendering\Standing;
use PHPUnit\Framework\TestCase;

final class StandingTest extends TestCase
{
    public function testItSaysWhenTheRendererIsOff(): void
    {
        $queued = ['status' => 'queued', 'log' => null];
        $running = ['status' => 'running', 'log' => 'Making shot 2 of 12 move'];
        foreach ([null, ['age' => 600]] as $gone) {
            self::assertTrue(Standing::of($queued, $gone)['off']);
            self::assertStringContainsString('not running', Standing::of($queued, $gone)['says']);
            self::assertStringContainsString('has stopped', Standing::of($running, $gone)['says']);
        }
        self::assertFalse(Standing::of($queued, ['age' => 10])['off']);
        self::assertSame(['off' => false, 'says' => 'Making shot 2 of 12 move'], Standing::of($running, ['age' => 10]));
    }
}
