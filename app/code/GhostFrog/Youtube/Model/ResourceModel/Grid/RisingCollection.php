<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\ResourceModel\Grid;

use GhostFrog\Youtube\Model\Videos;

/** The newest videos, by views an hour over their first two days. */
class RisingCollection extends VideoCollection
{
    protected const ORDER = 'velocity_48h';

    protected function _initSelect()
    {
        parent::_initSelect();
        $this->getSelect()->where('s.velocity_48h > 0')->where('main_table.published_at >= ?', Videos::risingSince());
        return $this;
    }
}
