<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Block\Adminhtml;

use GhostFrog\Youtube\Model\Collect\Popular;
use GhostFrog\Youtube\Model\Config;
use Magento\Backend\Block\AbstractBlock;
use Magento\Backend\Block\Context;

/** What is in the popular videos grid, above it. */
class PopularIntro extends AbstractBlock
{
    public function __construct(Context $context, private readonly Config $config, array $data = [])
    {
        parent::__construct($context, $data);
    }

    protected function _toHtml(): string
    {
        return '<div class="gfy"><p class="gfy-help">' . $this->escapeHtml(__('The most watched videos of the last %1 days '
            . 'from channels with up to %2 subscribers, so it is the topic pulling people in and not a famous channel. '
            . 'Each area is searched once a day, for English videos of 4 to 20 minutes. Views are YouTube\'s own counts, '
            . 'and some may come from adverts.', Popular::DAYS, number_format($this->config->maxSubscribers()))) . '</p></div>';
    }
}
