<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

/** The words of something written in Magento's editor, as Claude is given them. Pure. */
final class Plain
{
    public static function text(?string $html): string
    {
        $html = str_replace("\r\n", "\n", (string)$html);
        // Typed without the editor, it has no paragraphs of its own to keep, only line breaks.
        if (preg_match('~</?(?:p|br|div|ul|ol|li|h[1-6]|strong|em|b|i|u|span|a|table|blockquote)\b[^>]*>~i', $html) !== 1) {
            return trim($html);
        }
        $text = preg_replace(['~\s*\n\s*~', '~<li\b[^>]*>~i', '~<br\s*/?>~i', '~</(?:li|tr)>~i', '~</(?:p|div|h[1-6]|ul|ol|table|blockquote)>~i'], [' ', '- ', "\n", "\n", "\n\n"], $html);
        $text = str_replace("\u{a0}", ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return trim(preg_replace(['~[ \t]*\n[ \t]*~', '~\n{3,}~', '~[ \t]{2,}~'], ["\n", "\n\n", ' '], $text));
    }
}
