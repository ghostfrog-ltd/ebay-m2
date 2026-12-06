<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\PriceRefresh;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Turns a Trading GetItem reply into the Browse item shape Observation reads, so price checks can spend the
 * Trading allowance while every Observation rule still applies.
 *
 * Browse prices on EBAY_GB include eBay's Buyer Protection Fee on private sellers' items; Trading prices do not.
 * The fee is added here for private sellers so stored prices keep meaning what buyers pay before postage.
 * Items located abroad are left to Browse, which adds import VAT at its own exchange rate.
 */
final class TradingItem
{
    /** eBay codes meaning the listing no longer exists or cannot be viewed. */
    private const GONE = [17, 1505, 21920397];

    /**
     * @return array<string, mixed>|null Browse-shaped item, or null when eBay says the listing is gone
     * @throws TradingItemUnsupported when the reply cannot be mapped faithfully (variations, unknown seller type)
     */
    public function parse(string $xml, string $itemId): ?array
    {
        $document = new DOMDocument();
        if ($xml === '' || !$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->doctype !== null || $document->documentElement?->localName !== 'GetItemResponse'
        ) {
            throw new RuntimeException('Invalid eBay GetItem XML.');
        }
        $xpath = new DOMXPath($document);
        $root = $document->documentElement;
        $ack = $this->text($xpath, $root, 'Ack');
        if (!in_array($ack, ['Success', 'Warning'], true)) {
            $codes = [];
            foreach ($xpath->query('./*[local-name()="Errors"]', $root) as $error) {
                $codes[] = (int)$this->text($xpath, $error, 'ErrorCode');
            }
            if (array_intersect($codes, [518, 21919144])) {
                throw new RuntimeException('eBay Trading API quota reached.', 429);
            }
            if (array_intersect($codes, [931, 932, 16110, 21917053])) {
                throw new RuntimeException('eBay rejected the Trading user token.', 401);
            }
            if ($codes !== [] && array_diff($codes, self::GONE) === []) {
                return null;
            }
            throw new RuntimeException(sprintf(
                'eBay GetItem failed (Ack %s, codes %s).',
                $ack === '' ? 'missing' : $ack,
                $codes === [] ? 'none' : implode(',', $codes)
            ));
        }

        $item = $xpath->query('./*[local-name()="Item"]', $root)->item(0);
        if (!$item instanceof DOMElement || $this->text($xpath, $item, 'ItemID') !== $itemId) {
            throw new RuntimeException('eBay GetItem returned a different or missing item.');
        }
        if ($xpath->query('./*[local-name()="Variations"]', $item)->length > 0) {
            throw new TradingItemUnsupported('Multi-variation listing.');
        }
        // Browse adds UK import VAT and its own exchange rate to items located abroad; only UK items map exactly.
        if ($this->text($xpath, $item, 'Country') !== 'GB' || $this->text($xpath, $item, 'Currency') !== 'GBP') {
            throw new TradingItemUnsupported('Item located outside the UK.');
        }
        $sellerType = $this->path($xpath, $item, 'Seller/SellerInfo/SellerBusinessType');
        if (!in_array($sellerType, ['Private', 'Commercial'], true)) {
            throw new TradingItemUnsupported('Unknown seller business type.');
        }
        $private = $sellerType === 'Private';

        $type = $this->text($xpath, $item, 'ListingType');
        $bids = $this->path($xpath, $item, 'SellingStatus/BidCount');
        $bidCount = ctype_digit($bids) ? (int)$bids : null;
        $current = $this->money($xpath, $item, 'SellingStatus/ConvertedCurrentPrice', $private);
        $options = [];
        $result = ['itemId' => 'v1|' . $itemId . '|0'];
        if ($type === 'Chinese') {
            $options[] = 'AUCTION';
            $result['currentBidPrice'] = $current;
            $result['minimumPriceToBid'] = $this->money($xpath, $item, 'SellingStatus/MinimumToBid', $private);
            $result['bidCount'] = $bidCount;
            $bin = $this->money($xpath, $item, 'ListingDetails/ConvertedBuyItNowPrice', $private);
            $reserveOpen = $this->path($xpath, $item, 'ListingDetails/HasReservePrice') === 'true'
                && $this->path($xpath, $item, 'SellingStatus/ReserveMet') !== 'true';
            // eBay withdraws Buy It Now from an auction once it has a bid, unless the reserve is still unmet.
            if ($bin !== null && (float)$bin['value'] > 0 && ($bidCount === 0 || $reserveOpen)) {
                $options[] = 'FIXED_PRICE';
                $result['price'] = $bin;
            }
        } elseif (in_array($type, ['FixedPriceItem', 'StoresFixedPrice'], true)) {
            $options[] = 'FIXED_PRICE';
            $result['price'] = $current;
        }
        if (in_array('FIXED_PRICE', $options, true)
            && $this->path($xpath, $item, 'BestOfferDetails/BestOfferEnabled') === 'true'
        ) {
            $options[] = 'BEST_OFFER';
        }
        $result['buyingOptions'] = $options;

        // Browse gives no end date for Good 'Til Cancelled listings; Trading reports the next renewal.
        $end = $this->path($xpath, $item, 'ListingDetails/EndTime');
        if ($end !== '' && $this->text($xpath, $item, 'ListingDuration') !== 'GTC') {
            $result['itemEndDate'] = $end;
        }

        $quantity = $this->text($xpath, $item, 'Quantity');
        $sold = $this->path($xpath, $item, 'SellingStatus/QuantitySold');
        $left = ctype_digit($quantity) ? (int)$quantity - (ctype_digit($sold) ? (int)$sold : 0) : null;
        $active = $this->path($xpath, $item, 'SellingStatus/ListingStatus') === 'Active';
        $result['estimatedAvailabilities'] = [[
            'estimatedAvailabilityStatus' => $active && ($left === null || $left > 0) ? 'IN_STOCK' : 'OUT_OF_STOCK',
        ] + ($left === null ? [] : ['estimatedAvailableQuantity' => max(0, $left)])];

        return $result;
    }

    /** eBay UK Buyer Protection Fee in pence: 10p plus 7% to £20, 4% from £20 to £300, 2% from £300 to £4,000. */
    public static function buyerProtectionFee(int $pence): int
    {
        if ($pence <= 0) {
            return 0;
        }
        $fee = 0.07 * min($pence, 2000)
            + 0.04 * max(0, min($pence, 30000) - 2000)
            + 0.02 * max(0, min($pence, 400000) - 30000);
        return 10 + (int)round($fee, 0, PHP_ROUND_HALF_UP);
    }

    private function money(DOMXPath $xpath, DOMElement $item, string $path, bool $private): ?array
    {
        $node = $xpath->query('./' . $this->steps($path), $item)->item(0);
        if (!$node instanceof DOMElement) {
            return null;
        }
        $value = trim($node->textContent);
        if (!preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', $value, $amount)) {
            return ['value' => $value, 'currency' => $node->getAttribute('currencyID')];
        }
        $pence = (int)$amount[1] * 100 + (int)str_pad($amount[2] ?? '', 2, '0');
        if ($private) {
            $pence += self::buyerProtectionFee($pence);
        }
        return [
            'value' => sprintf('%d.%02d', intdiv($pence, 100), $pence % 100),
            'currency' => $node->getAttribute('currencyID'),
        ];
    }

    private function path(DOMXPath $xpath, DOMElement $node, string $path): string
    {
        return trim($xpath->evaluate('string(./' . $this->steps($path) . ')', $node));
    }

    private function steps(string $path): string
    {
        return implode('/', array_map(
            static fn(string $name): string => '*[local-name()="' . $name . '"]',
            explode('/', $path)
        ));
    }

    private function text(DOMXPath $xpath, DOMElement $node, string $name): string
    {
        return $this->path($xpath, $node, $name);
    }
}
