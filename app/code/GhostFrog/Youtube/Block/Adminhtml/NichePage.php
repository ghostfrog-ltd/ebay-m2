<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Block\Adminhtml;

use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Demo;
use GhostFrog\Youtube\Model\Metrics\NicheReport;
use GhostFrog\Youtube\Model\Niches;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** The niche comparison and the niche form. */
class NichePage extends Template
{
    protected $_template = 'GhostFrog_Youtube::niches.phtml';

    public function __construct(
        Context $context,
        private readonly NicheReport $report,
        private readonly Niches $niches,
        private readonly Config $config,
        private readonly Demo $demo,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function rows(): array
    {
        return $this->report->rows();
    }

    public function switchedOff(): array
    {
        return array_filter($this->niches->all(), static fn(array $niche): bool => !$niche['active']);
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function canLoadDemo(): bool
    {
        return !$this->config->canCollect() && !$this->demo->loaded();
    }

    public function daysCollected(): float
    {
        return $this->report->daysCollected();
    }

    /** The niche being edited, or an empty one to add. */
    public function edited(): array
    {
        return $this->niches->get((int)$this->getRequest()->getParam('niche_id'))
            ?? ['niche_id' => 0, 'name' => '', 'queries' => [], 'brief' => '', 'active' => true];
    }
}
