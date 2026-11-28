<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model\Demand;

use GhostFrog\EbayInsights\Model\State;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Full rebuild of the Repeat Demand table. Rows are written into a fresh copy of the table, then swapped in
 * with one atomic RENAME TABLE, so the grid never sees an empty or half-built report.
 */
class Rebuild
{
    public const TABLE = 'ghostfrog_ebay_insights_demand';
    private const LOCK = 'ghostfrog_insights_demand_rebuild';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Builder $builder,
        private readonly State $state,
        private readonly LockManagerInterface $locks,
        private readonly LoggerInterface $logger
    ) {
    }

    /** @return int|null Rows written, or null when another rebuild holds the lock. */
    public function full(): ?int
    {
        if (!$this->locks->lock(self::LOCK, 0)) {
            return null;
        }
        $started = microtime(true);
        $now = gmdate('Y-m-d H:i:s');
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $building = $table . '_build';
        $old = $table . '_old';
        try {
            $this->state->set(State::STARTED_AT, $now);
            $rows = $this->builder->rows($now);

            $db->query(sprintf('DROP TABLE IF EXISTS %s', $db->quoteIdentifier($building)));
            $db->query(sprintf('CREATE TABLE %s LIKE %s', $db->quoteIdentifier($building), $db->quoteIdentifier($table)));
            foreach (array_chunk($rows, 500) as $batch) {
                $db->insertMultiple($building, $batch);
            }
            $db->query(sprintf('DROP TABLE IF EXISTS %s', $db->quoteIdentifier($old)));
            $db->query(sprintf('RENAME TABLE %1$s TO %2$s, %3$s TO %1$s', $db->quoteIdentifier($table),
                $db->quoteIdentifier($old), $db->quoteIdentifier($building)));
            $db->query(sprintf('DROP TABLE %s', $db->quoteIdentifier($old)));

            $this->state->set(State::REBUILT_AT, $now);
            $this->state->set(State::ROWS, (string)count($rows));
            $this->state->set(State::SECONDS, (string)round(microtime(true) - $started, 1));
            $this->state->set(State::ERROR, null);
            return count($rows);
        } catch (Throwable $exception) {
            $db->query(sprintf('DROP TABLE IF EXISTS %s', $db->quoteIdentifier($building)));
            $this->state->set(State::ERROR, gmdate('Y-m-d H:i:s') . ' ' . $exception->getMessage());
            $this->logger->error('Repeat Demand rebuild failed', ['exception' => $exception]);
            throw $exception;
        } finally {
            $this->locks->unlock(self::LOCK);
        }
    }
}
