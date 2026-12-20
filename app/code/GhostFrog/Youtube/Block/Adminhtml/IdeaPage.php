<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Block\Adminhtml;

use GhostFrog\Youtube\Model\Claude\Spend;
use GhostFrog\Youtube\Model\Config;
use GhostFrog\Youtube\Model\Ideas\Reports;
use GhostFrog\Youtube\Model\Niches;
use GhostFrog\Youtube\Model\Videos;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** Claude's episode ideas. Other modules can add a button to each one in the "actions" container. */
class IdeaPage extends Template
{
    protected $_template = 'GhostFrog_Youtube::ideas.phtml';

    public function __construct(
        Context $context,
        private readonly Reports $reports,
        private readonly Niches $niches,
        private readonly Videos $videos,
        private readonly Config $config,
        private readonly Spend $spend,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function niches(): array
    {
        return $this->niches->all(true);
    }

    public function reports(): array
    {
        return $this->reports->latest((int)$this->getRequest()->getParam('niche_id') ?: null);
    }

    /** @return array<string, array> The evidence videos we still hold, by YouTube ID. */
    public function evidence(array $report): array
    {
        return $this->videos->byYoutubeId(array_values(array_unique(array_merge([],
            ...array_column($report['payload']['ideas'] ?? [], 'evidence')))));
    }

    public function canAsk(): bool
    {
        return $this->config->claudeEnabled() && !$this->needApproval();
    }

    public function needApproval(): bool
    {
        return $this->reports->needApproval();
    }

    public function spent(): float
    {
        return $this->spend->thisMonth();
    }

    public function budget(): float
    {
        return $this->config->claudeMonthlyBudget();
    }

    /** The buttons other modules add for one idea. */
    public function actions(int $reportId, int $index): string
    {
        $html = '';
        foreach ($this->getLayout()->getChildBlocks('ghostfrog_youtube_idea_actions') as $child) {
            $html .= $child->setData('report_id', $reportId)->setData('idea_index', $index)->toHtml();
        }
        return $html;
    }
}
