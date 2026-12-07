<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use RuntimeException;

/** The API refused the key: expired, revoked, wrong or without permission. */
class KeyRejectedException extends RuntimeException
{
}
