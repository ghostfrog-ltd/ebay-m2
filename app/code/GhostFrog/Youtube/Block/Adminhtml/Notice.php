<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Block\Adminhtml;

use GhostFrog\Youtube\Model\Collect\Popular;
use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Demo;
use GhostFrog\Youtube\Model\Status;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/** What is missing or went wrong, and where the data comes from, above every YouTube page. */
class Notice extends Template
{
    protected $_template = 'GhostFrog_Youtube::notice.phtml';

    public function __construct(
        Context $context,
        private readonly Config $config,
        private readonly Demo $demo,
        private readonly Status $status,
        private readonly Popular $popular,
        private readonly TimezoneInterface $timezone,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function hasKey(): bool
    {
        return $this->config->canCollect();
    }

    public function isScored(): bool
    {
        return $this->config->amendmentAccepted();
    }

    public function hasDemo(): bool
    {
        return $this->demo->loaded();
    }

    public function configUrl(): string
    {
        return $this->getUrl('adminhtml/system_config/edit/section/ghostfrog_youtube');
    }

    /** @return array<string, string> Job => what went wrong the last time it ran. */
    public function problems(): array
    {
        $problems = [];
        foreach (['stats' => 'Refreshing videos', 'uploads' => 'Reading uploads', 'daily' => 'The daily job'] as $job => $name) {
            $last = $this->status->last($job);
            if ($last !== null && $last['failed'] && $this->hasKey()) {
                $problems[$name] = $last['summary'];
            }
        }
        return $problems;
    }

    /** On Popular Now, when its own counts were read: the other jobs run far more often and do not touch them. */
    public function lastCollected(): ?string
    {
        $times = array_filter($this->getData('popular') ? [$this->popular->lastRead()] : array_map(
            fn(string $job): ?string => $this->status->last($job)['at'] ?? null, ['stats', 'uploads', 'daily']));
        return $times === [] ? null : $this->timezone->formatDateTime(
            new \DateTime(max($times), new \DateTimeZone('UTC')), \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT);
    }
}
