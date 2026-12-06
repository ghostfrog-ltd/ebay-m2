<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\PriceRefresh;

use RuntimeException;

/** A Trading reply that cannot be mapped to a price check faithfully; the listing is checked through Browse. */
final class TradingItemUnsupported extends RuntimeException
{
}
