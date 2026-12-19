<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Api;

use DateTimeImmutable;
use DateTimeZone;
use GhostFrog\Youtube\Model\Config;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;

/**
 * Counts API use against our own daily limits. YouTube gives 100 searches a day in one bucket and 10,000 units
 * for everything else, both reset at midnight Pacific time.
 */
class Quota
{
    public const UNITS = 'units';
    public const SEARCH = 'search';
    private const TABLE = 'ghostfrog_yt_api_usage';

    public function __construct(private readonly ResourceConnection $resource, private readonly Config $config)
    {
    }

    /** Call before each request; a failed request still costs quota. */
    public function spend(string $bucket): void
    {
        if ($this->used($bucket) >= $this->limit($bucket)) {
            throw new QuotaException(sprintf('Today\'s own limit of %d %s is used up.', $this->limit($bucket),
                $bucket === self::SEARCH ? 'searches' : 'units'), 'ownLimit');
        }
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName(self::TABLE),
            ['day' => self::day(), 'bucket' => $bucket, 'used' => 1], ['used' => new Expression('used + 1')]);
    }

    public function used(string $bucket): int
    {
        $db = $this->resource->getConnection();
        return (int)$db->fetchOne($db->select()->from($this->resource->getTableName(self::TABLE), ['used'])
            ->where('day = ?', self::day())->where('bucket = ?', $bucket));
    }

    public function limit(string $bucket): int
    {
        return $bucket === self::SEARCH ? $this->config->dailySearches() : $this->config->dailyUnits();
    }

    public static function day(?int $time = null): string
    {
        return (new DateTimeImmutable('@' . ($time ?? time())))
            ->setTimezone(new DateTimeZone('America/Los_Angeles'))->format('Y-m-d');
    }
}
