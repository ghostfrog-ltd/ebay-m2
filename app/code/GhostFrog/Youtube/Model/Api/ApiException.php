<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Api;

use RuntimeException;

/** The YouTube API refused or failed a call. */
class ApiException extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = '', int $status = 0,
        ?\Throwable $previous = null)
    {
        parent::__construct($message, $status, $previous);
    }
}
