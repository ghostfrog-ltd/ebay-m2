<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Comps;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

/**
 * Where an auction is likely to finish: the median final price of sold auctions for the same model and grade,
 * or of all sales when too few auctions have sold, and never below the bid already placed. Other sale types get
 * no prediction, since they sell at their asking price. Final prices are stored without eBay's Buyer Protection fee,
 * so it is added to the median: the bid it is compared with includes it.
 */
final class FinishingPrice
{
    public const MIN_AUCTION_SALES = 3;

    public static function sql(
        ResourceConnection $resource,
        string $alias,
        string $priceColumn,
        string $keyColumn = 'model_key',
        string $gradeColumn = 'condition_grade'
    ): Expression {
        return new Expression(sprintf(
            "(SELECT IF(%1\$s.sale_type = 'auction', GREATEST(%1\$s.%2\$s, %6\$s), NULL)"
            . ' FROM %3$s AS gf_finish'
            . ' WHERE gf_finish.model_key = %1$s.%4$s AND gf_finish.condition_grade = %1$s.%5$s)',
            $alias,
            $priceColumn,
            $resource->getConnection()->quoteIdentifier($resource->getTableName(Index::TABLE)),
            $keyColumn,
            $gradeColumn,
            Pricing::withBuyerProtectionSql(sprintf('IF(gf_finish.auction_samples >= %d,'
                . ' gf_finish.auction_median_final_price, gf_finish.median_final_price)', self::MIN_AUCTION_SALES))
        ));
    }
}
