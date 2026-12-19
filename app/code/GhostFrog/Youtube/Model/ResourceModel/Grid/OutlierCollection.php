<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\ResourceModel\Grid;

use GhostFrog\Youtube\Model\Config;
use Magento\Framework\App\ObjectManager;

/** Recent videos well above their channel's usual views. */
class OutlierCollection extends VideoCollection
{
    protected function _initSelect()
    {
        parent::_initSelect();
        // Called from the parent constructor, so the settings cannot be injected in time.
        $config = ObjectManager::getInstance()->get(Config::class);
        $this->getSelect()->where('s.outlier_score >= ?', $config->outlierFrom())
            ->where('main_table.published_at >= ?', gmdate('Y-m-d H:i:s', time() - $config->windowDays() * 86400));
        return $this;
    }
}
