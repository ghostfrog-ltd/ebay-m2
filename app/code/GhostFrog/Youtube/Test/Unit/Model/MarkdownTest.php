<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Test\Unit\Model;

use GhostFrog\Youtube\Model\Markdown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarkdownTest extends TestCase
{
    #[DataProvider('documents')]
    public function testToHtml(string $markdown, string $expected): void
    {
        self::assertSame($expected, str_replace("\n", '', (new Markdown())->toHtml($markdown)));
    }

    public static function documents(): array
    {
        return [
            'heading, one level down' => ['## 1. Goal', '<h3>1. Goal</h3>'],
            'bold and italic' => ['**Data** picks *one* topic', '<p><strong>Data</strong> picks <em>one</em> topic</p>'],
            'code keeps its stars' => ['`a*b*c` ok', '<p><code>a*b*c</code> ok</p>'],
            'code inside italic' => ['*in `m2-ebay` now.*', '<p><em>in <code>m2-ebay</code> now.</em></p>'],
            'rule' => ['---', '<hr/>'],
            'list straight after a paragraph' => ["Both:\n1. One\n2. Two", '<p>Both:</p><ol><li>One</li><li>Two</li></ol>'],
            'checkboxes' => [
                "- [ ] Open\n- [x] Done",
                '<ul><li class="task"><input type="checkbox" disabled="disabled"/> Open</li>'
                . '<li class="task"><input type="checkbox" disabled="disabled" checked="checked"/> Done</li></ul>',
            ],
            'brackets that are not a checkbox or link' => ['`[✔ …]` = [human]', '<p><code>[✔ …]</code> = [human]</p>'],
            'table' => [
                "| A | B |\n|---|---|\n| 1 | **2** |",
                '<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1</td><td><strong>2</strong></td></tr>'
                . '</tbody></table>',
            ],
            'code block is left as written' => ["```\n| **a** <b>\n```", '<pre><code>| **a** &lt;b&gt;</code></pre>'],
            'html is escaped' => ['<script>x</script>', '<p>&lt;script&gt;x&lt;/script&gt;</p>'],
            'web link' => [
                '[Docs](https://example.com/a?b=1&c=2)',
                '<p><a href="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">Docs</a></p>',
            ],
            'script link is not a link' => ['[x](javascript:alert)', '<p>[x](javascript:alert)</p>'],
        ];
    }
}
