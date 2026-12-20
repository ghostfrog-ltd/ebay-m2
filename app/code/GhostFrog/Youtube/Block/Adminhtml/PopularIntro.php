<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Block\Adminhtml;

use GhostFrog\Youtube\Model\Collect\Popular;
use Magento\Backend\Block\AbstractBlock;

/** What is in the popular videos grid, above it. */
class PopularIntro extends AbstractBlock
{
    protected function _toHtml(): string
    {
        return '<div class="gfy"><p class="gfy-help">' . $this->escapeHtml(__('The most watched videos of the last %1 days, '
            . 'across all of YouTube and in each of its own categories, which is the Area. Searched once a day, for English '
            . 'videos of 4 to 20 minutes. To leave out famous channels, so it is the topic pulling people in, use Filters, '
            . 'then Channel Size. Views are YouTube\'s own counts, and some may come from adverts.', Popular::DAYS)) . '</p></div>';
    }
}
