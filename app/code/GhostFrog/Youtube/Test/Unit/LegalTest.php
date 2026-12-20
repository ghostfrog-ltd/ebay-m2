<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Test\Unit;

use GhostFrog\Youtube\Model\Markdown;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** YouTube's developer policies name these links. Losing one could cost the API key. */
final class LegalTest extends TestCase
{
    #[TestWith(['PRIVACY.md'])]
    #[TestWith(['TERMS.md'])]
    public function testRequiredLinks(string $file): void
    {
        $html = (new Markdown())->toHtml((string)file_get_contents(dirname(__DIR__, 2) . '/docs/' . $file));
        self::assertStringContainsString('YouTube API Services', $html);
        self::assertStringContainsString('href="https://www.youtube.com/t/terms"', $html);
        self::assertStringContainsString('href="http://www.google.com/policies/privacy"', $html);
    }
}
