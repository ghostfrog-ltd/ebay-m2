<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Model\Bid;

use GhostFrog\EbayLedger\Api\MyBidsInterface;
use GhostFrog\EbayLedger\Model\Account;
use GhostFrog\EbayLedger\Model\Account\Tokens;
use GhostFrog\EbayLedger\Model\Ebay\TradingClient;
use GhostFrog\EbayLedger\Model\Ebay\Xml;
use GhostFrog\EbayLedger\Model\ResourceModel\Account\CollectionFactory;
use RuntimeException;

/**
 * Your bids from Trading GetMyeBayBuying. eBay closes the Trading API by 30 June 2027. Its replacement is the
 * GraphQL Auction API's userBiddingActivity (scope buy.auction.read), which eBay has not yet granted to the
 * keyset. Once it has, only this class needs replacing.
 */
class TradingBids implements MyBidsInterface
{
    private const PAGE_SIZE = 200;
    private const MAX_PAGES = 10;

    public function __construct(
        private readonly CollectionFactory $accounts,
        private readonly Tokens $tokens,
        private readonly TradingClient $client
    ) {
    }

    public function recent(int $days): array
    {
        $accounts = $this->accounts->create()
            ->addFieldToFilter('enabled', 1)
            ->addFieldToFilter('role', ['in' => [Account::ROLE_BUYER, Account::ROLE_BOTH]])
            ->addFieldToFilter('refresh_token', ['notnull' => true]);
        $bids = [];
        $asked = 0;
        foreach ($accounts as $account) {
            $bids += $this->forAccount($account, max(1, min(60, $days)));
            ++$asked;
        }
        if ($asked === 0) {
            throw new RuntimeException('No eBay account that buys is connected under Ledger > Accounts.');
        }
        return $bids;
    }

    /**
     * One GetMyeBayBuying response. Pure, for tests.
     *
     * @param array $data The response as Xml::toArray() gives it.
     * @param string|null $username The account's eBay username, to tell whether its bid is the highest.
     * @return array<string, array{state: string, winning: ?bool, price_share: ?float}>
     */
    public static function parse(array $data, ?string $username): array
    {
        $bids = [];
        foreach (['BidList' => self::RUNNING, 'LostList' => self::LOST] as $list => $state) {
            foreach (Xml::list($data[$list]['ItemArray']['Item'] ?? null) as $item) {
                $id = Xml::text($item['ItemID'] ?? null);
                if ($id !== null) {
                    $bids[$id] = ['state' => $state,
                        'winning' => $state === self::LOST ? false : self::winning($item, $username),
                        'price_share' => self::priceShare($item)];
                }
            }
        }
        foreach (Xml::list($data['WonList']['OrderTransactionArray']['OrderTransaction'] ?? null) as $won) {
            // Items paid for together come as one Order; otherwise there is a Transaction on its own.
            $transactions = [...Xml::list($won['Transaction'] ?? null),
                ...Xml::list($won['Order']['TransactionArray']['Transaction'] ?? null)];
            foreach ($transactions as $transaction) {
                $id = Xml::text($transaction['Item']['ItemID'] ?? null);
                if ($id !== null) {
                    $bids[$id] = ['state' => self::WON, 'winning' => true, 'price_share' => null];
                }
            }
        }
        return $bids;
    }

    private function forAccount(Account $account, int $days): array
    {
        $token = $this->tokens->accessToken($account);
        $bids = [];
        for ($page = 1, $pages = 1; $page <= min($pages, self::MAX_PAGES); $page++) {
            $paged = sprintf('<Include>true</Include><Pagination><EntriesPerPage>%d</EntriesPerPage>'
                . '<PageNumber>%d</PageNumber></Pagination>', self::PAGE_SIZE, $page);
            $ended = "<DurationInDays>$days</DurationInDays>" . $paged;
            $data = Xml::toArray($this->client->call($token, 'GetMyeBayBuying',
                "<BidList>$paged</BidList><WonList>$ended</WonList><LostList>$ended</LostList>"));
            $bids += self::parse($data, Xml::text($account->getData('ebay_username')));
            foreach (['BidList', 'WonList', 'LostList'] as $list) {
                $pages = max($pages, (int)Xml::text($data[$list]['PaginationResult']['TotalNumberOfPages'] ?? null));
            }
        }
        return $bids;
    }

    private static function winning(array $item, ?string $username): ?bool
    {
        $winning = Xml::text($item['BiddingDetails']['Winning'] ?? null);
        if ($winning !== null) {
            return strtolower($winning) === 'true';
        }
        $highest = Xml::text($item['SellingStatus']['HighBidder']['UserID'] ?? null);
        return $highest === null || $username === null ? null : strcasecmp($highest, $username) === 0;
    }

    private static function priceShare(array $item): ?float
    {
        $bid = $item['BiddingDetails']['MaxBid'] ?? null;
        $price = $item['SellingStatus']['CurrentPrice'] ?? null;
        if ((float)Xml::amount($bid) <= 0 || (float)Xml::amount($price) <= 0
            || Xml::currency($bid) !== Xml::currency($price)) {
            return null;
        }
        return round(Xml::amount($bid) / Xml::amount($price), 6);
    }
}
