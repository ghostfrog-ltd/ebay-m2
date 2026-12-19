<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Api;

/** The day's quota is used up, ours or YouTube's. Jobs stop and carry on tomorrow. */
class QuotaException extends ApiException
{
}
