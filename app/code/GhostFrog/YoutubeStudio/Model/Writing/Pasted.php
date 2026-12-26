<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Writing;

use InvalidArgumentException;

/** The JSON in what was copied from a chat. There may be a sentence or a code fence around it. Pure. */
final class Pasted
{
    public static function json(string $text): array
    {
        $from = strpos($text, '{');
        $to = strrpos($text, '}');
        if ($from === false || $to === false || $to < $from) {
            throw new InvalidArgumentException(trim($text) === '' ? 'Paste Claude\'s answer in first.' : 'That is not JSON. Copy the whole of Claude\'s answer, from the first { to the last }.');
        }
        $answer = json_decode(substr($text, $from, $to - $from + 1), true);
        if (!is_array($answer)) {
            throw new InvalidArgumentException('The JSON is broken (' . json_last_error_msg() . '). Copy the whole of Claude\'s answer, or ask Claude to fix it.');
        }
        return $answer;
    }
}
