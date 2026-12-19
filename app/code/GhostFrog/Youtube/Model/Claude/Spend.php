<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Claude;

use GhostFrog\Youtube\Model\Config;
use Magento\Framework\App\ResourceConnection;

/**
 * What YouTube has spent on Claude this month, estimated from tokens. It shares one prepaid credit with Shadow,
 * which cannot bid without Claude, so YouTube stops at its own monthly budget.
 */
class Spend
{
    private const TABLE = 'ghostfrog_yt_claude_call';
    /** USD per million input and output tokens. An unknown model is counted at the dearest. */
    private const PRICES = [
        'claude-opus-5-5' => [4.0, 20.0], 'claude-sonnet-5-5' => [2.0, 10.0], 'claude-haiku-5-5' => [0.5, 2.5],
        'claude-fable-5-2' => [8.0, 40.0],
    ];
    private const UNKNOWN = [10.0, 50.0];
    private const SEARCH = 0.01;

    public function __construct(private readonly ResourceConnection $resource, private readonly Config $config)
    {
    }

    public static function cost(string $model, int $input, int $output, int $searches): float
    {
        [$in, $out] = self::PRICES[$model] ?? self::UNKNOWN;
        return round($input / 1e6 * $in + $output / 1e6 * $out + $searches * self::SEARCH, 4);
    }

    public function thisMonth(): float
    {
        $db = $this->resource->getConnection();
        return (float)$db->fetchOne($db->select()->from($this->resource->getTableName(self::TABLE), ['SUM(cost_usd)'])
            ->where('created_at >= ?', gmdate('Y-m-01 00:00:00')));
    }

    public function left(): float
    {
        return max(0.0, $this->config->claudeMonthlyBudget() - $this->thisMonth());
    }

    public function record(string $purpose, string $model, int $input, int $output, int $searches, ?string $error): void
    {
        $this->resource->getConnection()->insert($this->resource->getTableName(self::TABLE), [
            'purpose' => $purpose, 'model' => $model, 'input_tokens' => $input, 'output_tokens' => $output,
            'searches' => $searches, 'cost_usd' => self::cost($model, $input, $output, $searches),
            'error' => $error, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
