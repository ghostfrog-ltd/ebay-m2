<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\PriceRefresh;

use GhostFrog\Ebay\Model\Api\Usage;
use GhostFrog\Ebay\Model\Collection\BrowseClient;
use GhostFrog\Ebay\Model\Enrichment\TradingClient;
use RuntimeException;

/**
 * Reads one listing for a price check. Single listings go through Trading GetItem, whose daily allowance has
 * room to spare, leaving the Browse allowance for searches; multi-variation listings, and replies Trading
 * cannot map faithfully, use Browse getItem. Both return the Browse item shape, or null when eBay has no listing.
 */
final class ItemSource
{
    public function __construct(
        private readonly TradingClient $trading,
        private readonly TradingItem $parser,
        private readonly BrowseClient $browse,
        private readonly Usage $usage
    ) {
    }

    public function get(string $externalId): ?array
    {
        if (!$this->trading->configured() || !preg_match('/\A(?:v1\|)?[0-9]{1,20}(?:\|0)?\z/', $externalId)) {
            return $this->browse->getItem($externalId);
        }
        [$itemId, $xml] = $this->trading->getPriceXml($externalId);
        try {
            $item = $this->parser->parse($xml, $itemId);
        } catch (TradingItemUnsupported) {
            return $this->browse->getItem($externalId);
        } catch (RuntimeException $exception) {
            if ($exception->getCode() === 429) {
                throw $this->usage->recordThrottle(Usage::TRADING, []);
            }
            throw $exception;
        }
        return $item;
    }

    /**
     * The last-hour check of an auction that is not yet an opportunity. Trading first, so the check does not wait on
     * the Browse allowance that searches use up; Browse, within the prequalification budget, only for a listing
     * Trading cannot read. $onReservation runs once, just before the first call is sent.
     */
    public function candidate(string $externalId, int $browseBudget, int $refreshHeadroom, callable $onReservation): ?array
    {
        $reserved = false;
        $reserve = static function () use ($onReservation, &$reserved): void {
            $onReservation();
            $reserved = true;
        };
        if ($this->trading->configured() && preg_match('/\A(?:v1\|)?[0-9]{1,20}(?:\|0)?\z/', $externalId)) {
            [$itemId, $xml] = $this->trading->getPriceXml($externalId, Usage::CANDIDATE_PRICE_CHECK, $reserve);
            try {
                return $this->parser->parse($xml, $itemId);
            } catch (TradingItemUnsupported) {
                // Falls through to Browse; the listing's one check is already reserved.
            } catch (RuntimeException $exception) {
                if ($exception->getCode() === 429) {
                    throw $this->usage->recordThrottle(Usage::TRADING, []);
                }
                throw $exception;
            }
        }
        return $this->browse->getItem($externalId, $browseBudget, $refreshHeadroom, $reserved ? null : $reserve);
    }
}
