<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Model;

use Magento\Framework\App\ResourceConnection;

/** Small name/value store for rebuild state: when it was requested, started and finished, and the last error. */
class State
{
    public const TABLE = 'ghostfrog_ebay_insights_state';

    public const REQUESTED_AT = 'demand_requested_at';
    public const STARTED_AT = 'demand_started_at';
    public const REBUILT_AT = 'demand_rebuilt_at';
    public const ROWS = 'demand_rows';
    public const SECONDS = 'demand_seconds';
    public const ERROR = 'demand_error';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function get(string $name): ?string
    {
        $db = $this->resource->getConnection();
        $value = $db->fetchOne($db->select()->from($this->resource->getTableName(self::TABLE), ['value'])
            ->where('name = ?', $name));
        return $value === false || $value === null ? null : (string)$value;
    }

    public function set(string $name, ?string $value): void
    {
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName(self::TABLE), [
            'name' => $name, 'value' => $value, 'updated_at' => gmdate('Y-m-d H:i:s'),
        ], ['value', 'updated_at']);
    }

    /** A "Rebuild now" request is waiting when it is newer than the last rebuild start. */
    public function rebuildPending(): bool
    {
        $requested = $this->get(self::REQUESTED_AT);
        return $requested !== null && $requested > (string)$this->get(self::STARTED_AT);
    }
}
