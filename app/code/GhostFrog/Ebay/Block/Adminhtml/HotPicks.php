<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Block\Adminhtml;

use GhostFrog\Ebay\Model\HotPicks\Digest;
use GhostFrog\Ebay\Model\HotPicks\Sent;
use GhostFrog\Ebay\Model\HotPicks\Settings;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

class HotPicks extends Template
{
    private ?array $picks = null;

    public function __construct(
        Context $context,
        private readonly Digest $digest,
        private readonly Sent $sent,
        private readonly Settings $settings,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getSettings(): Settings
    {
        return $this->settings;
    }

    /** @return array<string, array> picks grouped by list, in list order */
    public function getGroups(): array
    {
        $this->picks ??= $this->settings->enabled() ? $this->digest->picks() : [];
        $groups = [];
        foreach (array_keys(Settings::LISTS) as $list) {
            if ($this->settings->count($list) > 0) {
                $groups[$list] = [];
            }
        }
        foreach ($this->picks as $pick) {
            $groups[$pick['list']][] = $pick;
        }
        return $groups;
    }

    public function ends(?string $utc): string
    {
        return $this->digest->ends($utc);
    }

    public function getLastSent(): string
    {
        $utc = $this->sent->lastSentAt();
        if ($utc === null) {
            return (string)__('never');
        }
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone($this->settings->timezone()))->format('D j M H:i');
    }

    public function getSendUrl(): string
    {
        return $this->getUrl('ghostfrog_ebay/hotpicks/send');
    }

    public function getConfigUrl(): string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'ghostfrog_ebay', '_fragment' => 'ghostfrog_ebay_hot_picks-link']);
    }

    public function getListUrl(string $list): string
    {
        return $this->getUrl([
            'working' => 'ghostfrog_ebay/opportunities/index',
            'faulty' => 'ghostfrog_ebay/faulty/index',
            'best_offer' => 'ghostfrog_ebay/bestoffer/index',
            'accessories' => 'ghostfrog_ebay/accessories/index',
        ][$list]);
    }
}
