<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ResourceModel\Listing\Grid;

use GhostFrog\Ebay\Model\Comps\FinishingPrice;
use GhostFrog\Ebay\Model\Comps\Listings;
use GhostFrog\Ebay\Model\Comps\Valuation;
use GhostFrog\Ebay\Model\ResourceModel\Source;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface as FetchStrategy;
use Magento\Framework\Data\Collection\EntityFactoryInterface as EntityFactory;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Psr\Log\LoggerInterface as Logger;

class Collection extends SearchResult
{
    private ResourceConnection $resourceConnection;
    private Listings $listings;
    private Valuation $valuation;

    public function __construct(
        EntityFactory $entityFactory,
        Logger $logger,
        FetchStrategy $fetchStrategy,
        EventManager $eventManager,
        ResourceConnection $resourceConnection,
        Listings $listings,
        Valuation $valuation,
        $mainTable,
        $resourceModel = null,
        $identifierName = null,
        $connectionName = null
    ) {
        // Set before the parent constructor, which runs _initSelect().
        $this->resourceConnection = $resourceConnection;
        $this->listings = $listings;
        $this->valuation = $valuation;
        parent::__construct(
            $entityFactory, $logger, $fetchStrategy, $eventManager,
            $mainTable, $resourceModel, $identifierName, $connectionName
        );
    }

    protected function _initSelect()
    {
        $this->getSelect()->from(['main_table' => $this->getMainTable()], [
            'id', 'external_id', 'title', 'source', 'status', 'sale_type', 'price_current',
            'bids_count', 'end_time', 'model_key', 'condition_grade', 'item_type', 'key_source', 'is_accessory',
        ])->where(Source::activeListing($this->resourceConnection, 'main_table'))
            ->where(Source::withinMaxBuy($this->resourceConnection, 'main_table'));
        $this->getSelect()->columns(['source_colour' => Source::colourOf($this->resourceConnection, 'main_table')]);
        $finish = FinishingPrice::sql($this->resourceConnection, 'main_table', 'price_current');
        $this->getSelect()->columns(['predicted_finishing_price' => $finish]);
        $this->addFilterToMap('predicted_finishing_price', $finish);
        return $this;
    }

    /**
     * Comps and sold median for every row on this page, and for listings that have not ended also the max safe
     * buy, profit and verdict, valued the same way as the opportunity grids. An auction is valued at its
     * predicted finishing price, since its bid stays low until the end; an auction with Buy It Now at its Buy It
     * Now price. Listings without a usable model key get nothing.
     */
    protected function _afterLoad()
    {
        parent::_afterLoad();
        $listings = [];
        foreach ($this->listings->byIds(array_map('intval', $this->getColumnValues('id'))) as $listing) {
            $item = $this->getItemById($listing['id']);
            if ($listing['sale_type'] === 'auction' && is_numeric($item?->getData('predicted_finishing_price'))) {
                $listing['price_current'] = $item->getData('predicted_finishing_price');
            } elseif ($listing['sale_type'] === 'both' && (float)$listing['price_bin_current'] > 0) {
                $listing['price_current'] = $listing['price_bin_current'];
            }
            $listings[] = $listing;
        }
        $now = gmdate('Y-m-d H:i:s');
        $values = $listings === [] ? [] : $this->valuation->forLiveBatch($listings);
        foreach ($this->getItems() as $id => $item) {
            $value = $values[$id] ?? null;
            if ($value === null) {
                // Not valued: no model key, or wording or a review that keeps it out of comps and opportunities.
                $key = strtolower(trim((string)$item->getData('model_key')));
                $item->setData('verdict', $key === '' || str_starts_with($key, 'unknown')
                    ? (string)__('No model key') : (string)__('Not valued'));
                continue;
            }
            $item->addData([
                'comp_count' => $value['comp_count'] ?? null,
                'sold_median' => isset($value['sold_median'])
                    ? number_format((float)$value['sold_median'], 2, '.', '') : null,
            ]);
            $end = $item->getData('end_time');
            if (in_array($item->getData('status'), ['sold', 'ended'], true) || ($end !== null && $end <= $now)) {
                $item->setData('verdict', (string)__('Ended'));
                continue;
            }
            $item->addData([
                'max_safe_buy' => $value['max_safe_buy'] ?? null,
                'expected_profit' => $value['expected_profit'] ?? null,
                'expected_roi_percent' => $value['expected_roi_percent'] ?? null,
                'verdict' => isset($value['signal']) ? (string)$value['signal'] : null,
            ]);
        }
        return $this;
    }

    protected function _renderOrders()
    {
        // Keep rows with equal sort values in a consistent order across pages.
        $this->_orders += ['id' => self::SORT_ORDER_DESC];
        return parent::_renderOrders();
    }
}
