<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Block\Adminhtml;

use GhostFrog\EbayLive\Model\Email\HourlyMail;
use GhostFrog\EbayLive\Model\Picks;
use GhostFrog\EbayLive\Model\Pot;
use GhostFrog\EbayLive\Model\Settings;
use GhostFrog\EbayLive\Model\Trader;
use GhostFrog\EbayShadow\Block\Adminhtml\Dashboard\ChangeChart;
use GhostFrog\EbayShadow\Model\Email\Format;
use GhostFrog\EbayShadow\Model\Report;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** Live's dashboard: the real pot and its items, laid out like a Shadow's tab. */
class Dashboard extends Template
{
    private ?array $collected = null;

    public function __construct(
        Context $context,
        private readonly HourlyMail $hourlyMail,
        private readonly Picks $picks,
        private readonly Pot $pot,
        private readonly Settings $settings,
        private readonly Trader $trader,
        private readonly Report $shadowReport,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function money(): array
    {
        return $this->collected()['money'];
    }

    /** Why Live is not picking now, or null when it is. */
    public function stoppedBy(): ?string
    {
        return $this->picks->stoppedBy();
    }

    /** The hourly email's sections, with links to the Ledger. */
    public function sections(): string
    {
        return $this->hourlyMail->sections($this->collected(),
            fn(int $id): string => $this->getUrl('ghostfrog_ledger/stockunit/edit', ['stock_unit_id' => $id]));
    }

    /** Live's limits in words. */
    public function limits(): string
    {
        $cost = $this->settings->maxCost();
        return (string)__('Chooses like %1, at most %2 an item, %3 at a time',
            $this->trader->followed()['name'] ?? __('the main Shadow settings'),
            $cost > 0 ? Format::money($cost) : __('its share of the pot'), $this->settings->maxOpen());
    }

    public function settingsUrl(): string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'ghostfrog_ebaylive']);
    }

    /** How the pot stands against its starting money: "Up £12.40 (+2.5%) from £500.00". */
    public function change(): string
    {
        ['start' => $start, 'value' => $value] = $this->money();
        $change = round($value - $start, 2);
        if (abs($change) < 0.005) {
            return (string)__('Level with its starting %1', Format::money($start));
        }
        return (string)__($change > 0 ? 'Up %1 (%2) from %3' : 'Down %1 (%2) from %3', Format::money(abs($change)),
            ChangeChart::percent($start > 0 ? 100 * $change / $start : 0.0), Format::money($start));
    }

    /** Live's line and that of the Shadow it follows. Empty until Live has looked at something. */
    public function chartLines(): array
    {
        $days = $this->pot->changeSeries($this->collected()['positions']);
        if ($days === []) {
            return [];
        }
        $lines = [['name' => 'Live', 'place' => 0, 'days' => $days]];
        $shadow = $this->trader->followed();
        if ($shadow !== null && (int)$shadow['pot_id'] > 0) {
            $lines[] = ['name' => $shadow['name'] . ' (simulated)', 'place' => 1,
                'days' => $this->shadowReport->changeSeries((int)$shadow['pot_id'])];
        }
        return $lines;
    }

    /** A piece of the Shadow dashboard's page: style, chart or chart_script. */
    public function part(string $name, array $data = []): string
    {
        return $this->getLayout()->createBlock(Template::class, '', ['data' => $data])
            ->setTemplate("GhostFrog_EbayShadow::dashboard/$name.phtml")->toHtml();
    }

    private function collected(): array
    {
        return $this->collected ??= $this->hourlyMail->collect();
    }
}
