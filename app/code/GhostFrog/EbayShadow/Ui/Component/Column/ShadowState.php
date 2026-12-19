<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Ui\Component\Column;

use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Config\Source\PotStatus;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

/** Whether a Shadow is trading, and if not, why. */
class ShadowState extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly Settings $settings,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    public function prepareDataSource(array $dataSource): array
    {
        foreach ($dataSource['data']['items'] ?? [] as $index => $item) {
            $dataSource['data']['items'][$index][$this->getData('name')] = (string)$this->state($item);
        }
        return $dataSource;
    }

    /** The same tests, in the same order, as Shadows::active() and the decision run. */
    private function state(array $shadow): \Magento\Framework\Phrase
    {
        return match (true) {
            !$this->settings->isActive() => __('Stopped: the main Mode setting is off'),
            $shadow['mode'] !== Settings::MODE_SHADOW => __('Off'),
            empty($shadow['pot_id']) => __('Waiting: no pot chosen'),
            $shadow['pot_status'] !== PotStatus::RUNNING => __('Waiting: its pot is %1', $shadow['pot_status']),
            $shadow['pot_start'] > gmdate('Y-m-d H:i:s') => __('Waiting for its pot\'s start date'),
            default => __('Trading'),
        };
    }
}
