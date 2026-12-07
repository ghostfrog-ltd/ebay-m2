<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use RuntimeException;

/** The Anthropic credit has run out or a spend limit was reached. */
class NoCreditException extends RuntimeException
{
}
