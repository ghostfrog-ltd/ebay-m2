<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\ResourceModel\Shadow;

use GhostFrog\EbayShadow\Model\ResourceModel\Shadow as ShadowResource;
use GhostFrog\EbayShadow\Model\Shadow;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    protected $_idFieldName = 'shadow_id';

    protected function _construct()
    {
        $this->_init(Shadow::class, ShadowResource::class);
    }
}
