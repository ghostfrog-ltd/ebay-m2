<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Claude;

use RuntimeException;

/** Claude cannot be asked now: no key, no credit left, or this month's YouTube budget is used up. */
class UnavailableException extends RuntimeException
{
}
