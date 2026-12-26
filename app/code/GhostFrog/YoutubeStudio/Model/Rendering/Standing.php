<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Rendering;

/** How a piece of work stands: whether the renderer is there to do it, and what to say about it. */
class Standing
{
    /** The renderer says it is there every 15 seconds, also in the middle of a long job. */
    private const SILENT_SECONDS = 90;

    public static function off(?array $renderer): bool
    {
        return $renderer === null || $renderer['age'] > self::SILENT_SECONDS;
    }

    /**
     * @param array{status: string, log: ?string} $job
     * @param array{age: int}|null $renderer
     * @return array{off: bool, says: string}
     */
    public static function of(array $job, ?array $renderer): array
    {
        $begun = $job['status'] !== 'queued';
        if (self::off($renderer)) {
            return ['off' => true, 'says' => $begun
                ? 'The renderer has stopped, so this is not getting any further. Start it again and it carries on.'
                : 'Nothing is being made yet: the renderer is not running. Start it and this begins by itself.'];
        }
        return ['off' => false, 'says' => $begun ? ((string)$job['log'] ?: 'The renderer is working on it.')
            : 'The renderer is running. This starts in a moment, or once it has finished what it is doing.'];
    }
}
