<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\ResourceModel\Grid;

use GhostFrog\Ebay\Model\Comps\FinishingPrice;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface as FetchStrategy;
use Magento\Framework\Data\Collection\EntityFactoryInterface as EntityFactory;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Psr\Log\LoggerInterface as Logger;

/** Shadow Buys: every decision, bought or skipped, with its pot and its item's lifecycle stage. */
class BuyCollection extends SearchResult
{
    private ResourceConnection $resourceConnection;

    public function __construct(
        EntityFactory $entityFactory,
        Logger $logger,
        FetchStrategy $fetchStrategy,
        EventManager $eventManager,
        ResourceConnection $resourceConnection,
        $mainTable,
        $resourceModel = null,
        $identifierName = null,
        $connectionName = null
    ) {
        // Set before the parent constructor, which runs _initSelect().
        $this->resourceConnection = $resourceConnection;
        parent::__construct(
            $entityFactory, $logger, $fetchStrategy, $eventManager,
            $mainTable, $resourceModel, $identifierName, $connectionName
        );
    }

    protected function _initSelect()
    {
        $this->getSelect()->from(['main_table' => $this->getMainTable()], [
            'decision_id', 'shadow_id', 'pot_id', 'listing_id', 'external_id', 'title', 'url', 'category', 'sale_type',
            'model_key', 'condition_grade', 'grade_confidence', 'comp_count', 'current_price', 'expected_price',
            'max_bid', 'predicted_resale', 'cautious_profit', 'roi_percent', 'cycle_days', 'score', 'outcome',
            'reason', 'evaluations', 'auction_end_at', 'decided_at',
            'exclude_skipped' => new Expression("IF(main_table.outcome = 'skipped', 0, 1)"),
        ])
            ->joinLeft(['p' => $this->getTable('ghostfrog_ebayshadow_pot')], 'p.pot_id = main_table.pot_id',
                ['pot_name' => 'name'])
            ->joinLeft(['i' => $this->getTable('ghostfrog_ebayshadow_item')], 'i.decision_id = main_table.decision_id',
                ['stage', 'price_paid', 'auction_result']);
        $finish = FinishingPrice::sql($this->resourceConnection, 'main_table', 'current_price');
        $this->getSelect()->columns(['predicted_finishing_price' => $finish]);
        $this->addFilterToMap('predicted_finishing_price', $finish);
        $this->addFilterToMap('decision_id', 'main_table.decision_id');
        $this->addFilterToMap('shadow_id', 'main_table.shadow_id');
        $this->addFilterToMap('pot_id', 'main_table.pot_id');
        $this->addFilterToMap('listing_id', 'main_table.listing_id');
        $this->addFilterToMap('stage', 'i.stage');
        $this->addFilterToMap('pot_name', 'p.name');
        return $this;
    }

    /**
     * "Exclude skipped" is a grid filter with no database column of its own: Yes keeps bought decisions only.
     */
    public function addFieldToFilter($field, $condition = null)
    {
        if ($field === 'exclude_skipped') {
            $value = is_array($condition) ? reset($condition) : $condition;
            if ((string)$value === '1') {
                $this->getSelect()->where('main_table.outcome <> ?', 'skipped');
            }
            return $this;
        }
        return parent::addFieldToFilter($field, $condition);
    }

    protected function _renderOrders()
    {
        $this->_orders += ['decided_at' => self::SORT_ORDER_DESC];
        return parent::_renderOrders();
    }
}
