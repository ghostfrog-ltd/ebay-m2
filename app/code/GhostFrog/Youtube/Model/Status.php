<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

use Magento\Framework\FlagManager;

/** When each job last ran and how it went, for the notice above every page. */
class Status
{
    private const PREFIX = 'ghostfrog_youtube_';

    public function __construct(private readonly FlagManager $flags)
    {
    }

    public function ran(string $job, string $summary, bool $failed = false): void
    {
        $this->flags->saveFlag(self::PREFIX . $job,
            ['at' => gmdate('Y-m-d H:i:s'), 'summary' => mb_substr($summary, 0, 500), 'failed' => $failed]);
    }

    /** @return array{at: string, summary: string, failed: bool}|null */
    public function last(string $job): ?array
    {
        $data = $this->flags->getFlagData(self::PREFIX . $job);
        return is_array($data) ? $data : null;
    }

    public function get(string $name): array
    {
        $data = $this->flags->getFlagData(self::PREFIX . $name);
        return is_array($data) ? $data : [];
    }

    public function set(string $name, array $data): void
    {
        $this->flags->saveFlag(self::PREFIX . $name, $data);
    }
}
