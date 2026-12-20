<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Shadow;

use GhostFrog\EbayShadow\Model\Config\OwnSettings;
use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\ResourceModel\Shadow\CollectionFactory;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;

/** The Shadow form's data, and the main setting each blank field falls back to. */
class DataProvider extends AbstractDataProvider
{
    /** Where the save keeps a form it refused. */
    public const TYPED = 'ghostfrog_ebayshadow_shadow_form';

    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly Settings $settings,
        private readonly DataPersistorInterface $typed,
        array $meta = [],
        array $data = []
    ) {
        $this->collection = $collectionFactory->create();
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
    }

    public function getData(): array
    {
        $data = [];
        foreach ($this->collection->getItems() as $shadow) {
            $row = $shadow->getData();
            $row['settings'] = [];
            foreach (Settings::decode($shadow->getData('settings')) as $key => $value) {
                $row['settings'][OwnSettings::field($key)] = $value;
            }
            $data[$shadow->getId()] = $row;
        }
        // A new Shadow has no ID yet.
        $data = $data ?: ['' => ['mode' => Settings::MODE_SHADOW]];
        $typed = $this->typed->get(self::TYPED);
        if (is_array($typed) && isset($data[(string)($typed['shadow_id'] ?? '')])) {
            $data[(string)($typed['shadow_id'] ?? '')] = $typed;
            $this->typed->clear(self::TYPED);
        }
        return $data;
    }

    public function getMeta(): array
    {
        $meta = parent::getMeta();
        $main = $this->settings->resolve();
        foreach (array_keys(Settings::SHADOW_OVERRIDABLE) as $key) {
            $field = OwnSettings::field($key);
            $notice = match (true) {
                $key !== 'claude/daily_limit' => __('Main setting: %1', OwnSettings::value($key, $main[$key])),
                $main[$key] === null => __('Blank is no limit, as in the main settings. 0 asks no new questions, and '
                    . 'only uses answers another Shadow already has.'),
                default => __('Blank gives an equal share of the main limit (%1 for all Shadows together). 0 asks no '
                    . 'new questions, and only uses answers another Shadow already has.', $main[$key]),
            };
            $meta[strstr($key, '/', true)]['children'][$field]['arguments']['data']['config']['notice'] = $notice;
        }
        return $meta;
    }
}
