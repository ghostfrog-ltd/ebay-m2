<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\ResourceModel\Grid;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;

/** Shadows with their pot, its cash and how many items are open. */
class ShadowCollection extends SearchResult
{
    protected function _initSelect()
    {
        $cash = $this->getConnection()->select()
            ->from(['m' => $this->getTable('ghostfrog_ebayshadow_cash_movement')], [new Expression('SUM(m.amount)')])
            ->where('m.pot_id = main_table.pot_id');
        $open = $this->getConnection()->select()
            ->from(['i' => $this->getTable('ghostfrog_ebayshadow_item')], [new Expression('COUNT(*)')])
            ->where('i.pot_id = main_table.pot_id')
            ->where("i.stage IN ('bidding', 'inbound', 'received', 'listed', 'outbound')");
        $this->getSelect()->from(['main_table' => $this->getMainTable()], [
            'shadow_id', 'name', 'mode', 'pot_id', 'settings', 'cash' => new Expression("($cash)"),
            'open_items' => new Expression("($open)"),
        ])->joinLeft(['p' => $this->getTable('ghostfrog_ebayshadow_pot')], 'p.pot_id = main_table.pot_id',
            ['pot_name' => 'name', 'pot_status' => 'status', 'pot_start' => 'start_date']);
        foreach (['shadow_id', 'name', 'mode', 'pot_id'] as $field) {
            $this->addFilterToMap($field, 'main_table.' . $field);
        }
        return $this;
    }
}
