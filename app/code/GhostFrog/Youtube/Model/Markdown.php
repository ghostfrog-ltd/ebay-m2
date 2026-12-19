<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

/**
 * Turns the plan's Markdown into HTML: headings, paragraphs, single-level lists, checkboxes, tables, quotes,
 * code blocks, rules, bold, italic, inline code and web links. All text is escaped before any tag is added.
 */
class Markdown
{
    private const FENCE = '/^\s*```/';
    private const HEADING = '/^(#{1,6})\s+(.+?)\s*#*$/';
    private const RULE = '/^\s*([-*_])(\s*\1){2,}\s*$/';
    private const QUOTE = '/^\s*>\s?/';
    private const BULLET = '/^\s*[-*+]\s+(.*)$/';
    private const NUMBER = '/^\s*\d+[.)]\s+(.*)$/';
    private const TABLE_DIVIDER = '/^\s*\|?(\s*:?-+:?\s*\|)+(\s*:?-+:?\s*)?$/';

    public function toHtml(string $markdown): string
    {
        $markdown = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $markdown);
        return $this->blocks(explode("\n", $markdown));
    }

    /** @param string[] $lines */
    private function blocks(array $lines): string
    {
        $html = '';
        $count = count($lines);
        for ($i = 0; $i < $count;) {
            $line = $lines[$i];
            if (trim($line) === '') {
                $i++;
            } elseif (preg_match(self::FENCE, $line)) {
                $code = [];
                for ($i++; $i < $count && !preg_match(self::FENCE, $lines[$i]); $i++) {
                    $code[] = $lines[$i];
                }
                $i++;
                $html .= '<pre><code>' . $this->escape(implode("\n", $code)) . "</code></pre>\n";
            } elseif (preg_match(self::HEADING, $line, $match)) {
                // One level down: the admin page already has its own h1.
                $level = min(6, strlen($match[1]) + 1);
                $html .= "<h$level>" . $this->inline($match[2]) . "</h$level>\n";
                $i++;
            } elseif (preg_match(self::RULE, $line)) {
                $html .= "<hr/>\n";
                $i++;
            } elseif (preg_match(self::QUOTE, $line)) {
                $quote = [];
                for (; $i < $count && preg_match(self::QUOTE, $lines[$i]); $i++) {
                    $quote[] = preg_replace(self::QUOTE, '', $lines[$i]);
                }
                $html .= "<blockquote>\n" . $this->blocks($quote) . "</blockquote>\n";
            } elseif ($this->startsTable($lines, $i)) {
                $head = $this->cells($line);
                $rows = [];
                for ($i += 2; $i < $count && str_contains($lines[$i], '|'); $i++) {
                    $rows[] = $this->cells($lines[$i]);
                }
                $html .= $this->table($head, $rows);
            } elseif (preg_match(self::BULLET, $line)) {
                $html .= $this->list('ul', self::BULLET, $lines, $i);
            } elseif (preg_match(self::NUMBER, $line)) {
                $html .= $this->list('ol', self::NUMBER, $lines, $i);
            } else {
                $text = [];
                do {
                    $text[] = trim($lines[$i++]);
                } while ($i < $count && !$this->startsBlock($lines, $i));
                $html .= '<p>' . $this->inline(implode("\n", $text)) . "</p>\n";
            }
        }
        return $html;
    }

    /** @param string[] $lines */
    private function startsBlock(array $lines, int $i): bool
    {
        if (trim($lines[$i]) === '' || $this->startsTable($lines, $i)) {
            return true;
        }
        foreach ([self::FENCE, self::HEADING, self::RULE, self::QUOTE, self::BULLET, self::NUMBER] as $pattern) {
            if (preg_match($pattern, $lines[$i])) {
                return true;
            }
        }
        return false;
    }

    /** @param string[] $lines */
    private function startsTable(array $lines, int $i): bool
    {
        return str_contains($lines[$i], '|') && preg_match(self::TABLE_DIVIDER, $lines[$i + 1] ?? '') === 1;
    }

    /** @param string[] $lines */
    private function list(string $tag, string $pattern, array $lines, int &$i): string
    {
        $items = [];
        for ($count = count($lines); $i < $count; $i++) {
            if (preg_match($pattern, $lines[$i], $match) && !preg_match(self::RULE, $lines[$i])) {
                $items[] = $match[1];
            } elseif (!$this->startsBlock($lines, $i)) {
                $items[array_key_last($items)] .= "\n" . trim($lines[$i]);
            } else {
                break;
            }
        }
        $html = "<$tag>\n";
        foreach ($items as $item) {
            if (preg_match('/^\[([ xX])\]\s+(.*)$/s', $item, $match)) {
                $checked = $match[1] === ' ' ? '' : ' checked="checked"';
                $html .= '<li class="task"><input type="checkbox" disabled="disabled"' . $checked . '/> '
                    . $this->inline($match[2]) . "</li>\n";
            } else {
                $html .= '<li>' . $this->inline($item) . "</li>\n";
            }
        }
        return $html . "</$tag>\n";
    }

    /** @return string[] */
    private function cells(string $line): array
    {
        $line = preg_replace('/^\||(?<!\\\\)\|$/', '', trim($line));
        return array_map(
            static fn (string $cell): string => str_replace('\|', '|', trim($cell)),
            preg_split('/(?<!\\\\)\|/', $line)
        );
    }

    /**
     * @param string[] $head
     * @param string[][] $rows
     */
    private function table(array $head, array $rows): string
    {
        $html = "<table>\n<thead><tr>";
        foreach ($head as $cell) {
            $html .= '<th>' . $this->inline($cell) . '</th>';
        }
        $html .= "</tr></thead>\n<tbody>\n";
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach (array_keys($head) as $column) {
                $html .= '<td>' . $this->inline($row[$column] ?? '') . '</td>';
            }
            $html .= "</tr>\n";
        }
        return $html . "</tbody>\n</table>\n";
    }

    private function inline(string $text): string
    {
        // Code spans are set aside first, so a * or _ inside one is left alone.
        $code = [];
        $text = preg_replace_callback('/`([^`]+)`/', function (array $match) use (&$code): string {
            $code[] = '<code>' . $this->escape($match[1]) . '</code>';
            return "\0" . (count($code) - 1) . "\0";
        }, $text);

        $text = $this->escape($text);
        $text = preg_replace(
            [
                '/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
                '/\*\*(?=\S)(.+?)(?<=\S)\*\*/s',
                '/(?<![*\w])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![*\w])/s',
            ],
            ['<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>', '<strong>$1</strong>', '<em>$1</em>'],
            $text
        );
        return preg_replace_callback('/\0(\d+)\0/', static fn (array $match): string => $code[(int)$match[1]], $text);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
