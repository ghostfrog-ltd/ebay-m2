<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model;

use Magento\Framework\Model\AbstractModel;

/** One trader: a name, a mode, the pot it spends and the settings it has changed from the main ones. */
class Shadow extends AbstractModel
{
    protected function _construct()
    {
        $this->_init(ResourceModel\Shadow::class);
    }
}
