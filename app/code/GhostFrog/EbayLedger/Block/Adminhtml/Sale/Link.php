<?php

declare(strict_types=1);

namespace GhostFrog\EbayLedger\Block\Adminhtml\Sale;

use GhostFrog\EbayLedger\Model\Sale\Suggestion;
use GhostFrog\EbayLedger\Model\Sale\Unmatched;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\ResourceConnection;

class Link extends Template
{
    public function __construct(
        Context $context,
        private readonly ResourceConnection $resource,
        private readonly Unmatched $unmatched,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getLine(): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->resource->getTableName('ghostfrog_ebayledger_sale_line'))
            ->where('sale_line_id = ?', (int)$this->getRequest()->getParam('sale_line_id')));
        return $row ?: null;
    }

    /** What could have sold: products still for sale, then items you never planned. */
    public function getChoices(): array
    {
        return $this->unmatched->choices();
    }

    /** The choice to offer first, if one is clearly the closest. */
    public function getSuggested(array $line, array $choices): ?string
    {
        return Suggestion::best((string)$line['title'], (string)$line['sold_at'], $choices)['value'] ?? null;
    }
}
