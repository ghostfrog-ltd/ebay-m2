<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Controller\Adminhtml\Channels;

use GhostFrog\Youtube\Controller\Adminhtml\Change;
use GhostFrog\Youtube\Model\Collect\Channels;
use InvalidArgumentException;
use Magento\Backend\App\Action\Context;
use Magento\Ui\Component\MassAction\Filter;

class MassStatus extends Change
{
    public function __construct(Context $context, private readonly Channels $channels, private readonly Filter $filter)
    {
        parent::__construct($context);
    }

    protected function change(): array
    {
        $count = $this->channels->setStatus($this->ticked(), (string)$this->getRequest()->getParam('status'));
        $this->messageManager->addSuccessMessage(__('%1 channel(s) updated.', $count));
        return [];
    }

    /** The ticked rows, or with "select all" every row the grid's filters let through. @return int[] */
    private function ticked(): array
    {
        // Without either, Magento's filter would take it to mean every row.
        if (!$this->getRequest()->getParam('selected') && !$this->getRequest()->getParam('excluded')) {
            throw new InvalidArgumentException('Tick some channels first.');
        }
        $component = $this->filter->getComponent();
        $this->filter->prepareComponent($component);
        $this->filter->applySelectionOnTargetProvider();
        $provider = $component->getContext()->getDataProvider();
        $provider->setLimit(0, 0);
        return array_map(static fn($row): int => (int)$row->getData('channel_id'),
            array_values($provider->getSearchResult()->getItems()));
    }
}
