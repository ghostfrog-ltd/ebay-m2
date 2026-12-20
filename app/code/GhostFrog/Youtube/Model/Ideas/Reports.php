<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Ideas;

use GhostFrog\Ebay\Api\SlackInterface;
use GhostFrog\Youtube\Model\Claude\Client;
use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Demo;
use GhostFrog\Youtube\Model\Niches;
use GhostFrog\Youtube\Model\Tables;
use GhostFrog\Youtube\Model\Videos;
use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/** Asks for and stores episode ideas. A page only queues a report; the minute cron job writes it. */
class Reports
{
    private const PENDING = 'pending';
    private const RUNNING = 'running';
    private const READY = 'ready';
    private const FAILED = 'failed';
    private const OUTLIERS = 40;
    private const RISING = 15;
    private const MIN_OUTLIERS = 3;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Niches $niches,
        private readonly Videos $videos,
        private readonly Client $claude,
        private readonly Config $config,
        private readonly Demo $demo,
        private readonly SlackInterface $slack,
        private readonly LoggerInterface $logger
    ) {
    }

    /** Ideas rest on scores, which YouTube does not allow before it approves them. Made-up channels are always scored. */
    public function needApproval(): bool
    {
        return !$this->config->amendmentAccepted() && !$this->demo->loaded();
    }

    /** @return bool False when one is already waiting for this area. */
    public function request(int $nicheId): bool
    {
        $db = $this->resource->getConnection();
        $waiting = $db->fetchOne($db->select()->from($this->table(), ['report_id'])->where('niche_id = ?', $nicheId)
            ->where('status IN (?)', [self::PENDING, self::RUNNING]));
        if ($waiting !== false) {
            return false;
        }
        $db->insert($this->table(), ['niche_id' => $nicheId, 'status' => self::PENDING,
            'created_at' => gmdate('Y-m-d H:i:s')]);
        return true;
    }

    /** @return int Reports finished, well or not. */
    public function runPending(): int
    {
        $db = $this->resource->getConnection();
        // The caller holds a lock, so one still marked running was cut off part way.
        $db->update($this->table(), ['status' => self::FAILED, 'error' => 'It was interrupted. Ask again.',
            'finished_at' => gmdate('Y-m-d H:i:s')], ['status = ?' => self::RUNNING]);
        $done = 0;
        foreach ($db->fetchPairs($db->select()->from($this->table(), ['report_id', 'niche_id'])
            ->where('status = ?', self::PENDING)->order('report_id ASC')) as $reportId => $nicheId) {
            $db->update($this->table(), ['status' => self::RUNNING], ['report_id = ?' => $reportId]);
            try {
                $payload = $this->write((int)$nicheId);
                $result = ['status' => self::READY, 'payload' => json_encode($payload,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)];
            } catch (Throwable $error) {
                $this->logger->warning('GhostFrog YouTube ideas: ' . $error->getMessage());
                $result = ['status' => self::FAILED, 'error' => $error->getMessage()];
            }
            $db->update($this->table(), $result + ['finished_at' => gmdate('Y-m-d H:i:s')],
                ['report_id = ?' => $reportId]);
            if ($result['status'] === self::READY) {
                $this->tell((int)$nicheId, $payload);
            }
            $done++;
        }
        return $done;
    }

    /** @return list<array> Newest first, each with its answer decoded. */
    public function latest(?int $nicheId, int $limit = 10): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from(['r' => $this->table()])
            ->join(['n' => $this->resource->getTableName(Tables::NICHE)], 'n.niche_id = r.niche_id', ['niche' => 'name'])
            ->order('r.report_id DESC')->limit($limit);
        if ($nicheId) {
            $select->where('r.niche_id = ?', $nicheId);
        }
        return array_map(static fn(array $row): array =>
            ['payload' => json_decode((string)$row['payload'], true) ?: []] + $row, $db->fetchAll($select));
    }

    /** One idea from a finished report, or null. */
    public function idea(int $reportId, int $index): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->table())->where('report_id = ?', $reportId));
        $idea = $row ? (json_decode((string)$row['payload'], true)['ideas'][$index] ?? null) : null;
        return $idea === null ? null : ['niche_id' => (int)$row['niche_id']] + $idea;
    }

    private function write(int $nicheId): array
    {
        $niche = $this->niches->get($nicheId);
        $outliers = $this->videos->outliers($nicheId, self::OUTLIERS);
        $rising = $this->videos->rising($nicheId, self::RISING);
        if (count($outliers) < self::MIN_OUTLIERS) {
            throw new \RuntimeException(sprintf('Only %d outliers so far, too few to suggest ideas from. It needs at '
                . 'least %d: give it a few more days, or add channels.', count($outliers), self::MIN_OUTLIERS));
        }
        $result = $this->claude->ask('ideas', Prompt::SYSTEM,
            Prompt::question($niche, $outliers, $rising, $this->config->windowDays()), Prompt::schema());
        $payload = Prompt::clean($result['answer'], array_column([...$outliers, ...$rising], 'yt_video_id'));
        if ($payload['ideas'] === []) {
            throw new \RuntimeException('Claude had no usable ideas.');
        }
        return $payload;
    }

    private function tell(int $nicheId, array $payload): void
    {
        if (!$this->config->slackIdeas() || !$this->slack->available()) {
            return;
        }
        $this->slack->sendText('YouTube ideas for ' . ($this->niches->get($nicheId)['name'] ?? '?') . ":\n"
            . implode("\n", array_map(static fn(array $idea): string => '• ' . $idea['working_title'], $payload['ideas'])));
    }

    private function table(): string
    {
        return $this->resource->getTableName(Tables::IDEA_REPORT);
    }
}
