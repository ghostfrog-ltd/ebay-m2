<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Block\Adminhtml;

use GhostFrog\EbayShadow\Block\Adminhtml\Dashboard\ChangeChart;
use GhostFrog\EbayShadow\Model\Config\OwnSettings;
use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Email\HourlyMail;
use GhostFrog\EbayShadow\Model\Pots;
use GhostFrog\EbayShadow\Model\Report;
use GhostFrog\EbayShadow\Model\Shadows;
use GhostFrog\EbayShadow\Model\ShadowState;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/**
 * The dashboard: a Compare tab with every Shadow side by side, and a tab for each with the hourly email's sections.
 * A pot that has traded but that no Shadow uses now has its own page too, so its results are never lost.
 */
class Dashboard extends Template
{
    private ?array $shadows = null;
    private ?array $oldPots = null;

    public function __construct(
        Context $context,
        private readonly Report $report,
        private readonly HourlyMail $hourlyMail,
        private readonly Shadows $store,
        private readonly Pots $pots,
        private readonly ShadowState $state,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Every Shadow, with what its tab and card need. summary is null for one without a pot.
     *
     * @return list<array{name: string, url: string, state: string, trading: bool, settings: string, edit: ?string,
     *     pot_id: int, pot_name: ?string, place: int, summary: ?array}>
     */
    public function shadows(): array
    {
        if ($this->shadows === null) {
            $this->shadows = [];
            foreach ($this->store->all() as $place => $shadow) {
                $id = (int)$shadow['shadow_id'];
                $this->shadows[] = [
                    'name' => (string)$shadow['name'],
                    'url' => $this->getUrl('*/*/index', ['shadow_id' => $id]),
                    'state' => (string)$this->state->describe($shadow),
                    'trading' => $this->state->isTrading($shadow),
                    'settings' => OwnSettings::describe(Settings::decode($shadow['settings'])),
                    'edit' => $this->getUrl('ghostfrog_shadow/shadows/edit', ['shadow_id' => $id]),
                    'shadow_id' => $id,
                    'place' => $place,
                ] + $this->potMoney((int)$shadow['pot_id'], $shadow['pot_name']);
            }
        }
        return $this->shadows;
    }

    /** Pots that have traded but that no Shadow uses now, in the same form as shadows(). */
    public function oldPots(): array
    {
        if ($this->oldPots === null) {
            $this->oldPots = [];
            foreach ($this->pots->all() as $pot) {
                $id = (int)$pot['pot_id'];
                if ($pot['shadow_id'] === null && $this->report->summary($id)['bids'] > 0) {
                    $this->oldPots[] = [
                        'name' => (string)$pot['name'],
                        'url' => $this->getUrl('*/*/index', ['pot_id' => $id]),
                        'state' => (string)__('No Shadow uses this pot'),
                        'trading' => false,
                        'settings' => '',
                        'edit' => null,
                        'shadow_id' => 0,
                        'place' => PHP_INT_MAX,
                    ] + $this->potMoney($id, $pot['name']);
                }
            }
        }
        return $this->oldPots;
    }

    private function potMoney(int $potId, ?string $name): array
    {
        return ['pot_id' => $potId, 'pot_name' => $name,
            'summary' => $potId > 0 ? $this->report->summary($potId) : null];
    }

    /** The Shadow or old pot whose tab is open, or null on Compare. With only one Shadow its tab opens first. */
    public function selected(): ?array
    {
        $shadowId = (int)$this->getRequest()->getParam('shadow_id');
        $potId = (int)$this->getRequest()->getParam('pot_id');
        foreach ([...$this->shadows(), ...$this->oldPots()] as $tab) {
            if (($shadowId > 0 && $tab['shadow_id'] === $shadowId) || ($potId > 0 && $tab['pot_id'] === $potId)) {
                return $tab;
            }
        }
        $compare = $this->getRequest()->getParam('tab') === 'compare';
        return !$compare && count($this->shadows()) === 1 ? $this->shadows()[0] : null;
    }

    public function compareUrl(): string
    {
        return $this->getUrl('*/*/index', ['tab' => 'compare']);
    }

    /** The hourly email's sections for one pot: its money, bids, holdings, sales and what its Shadow looked at. */
    public function hourlySections(int $potId): string
    {
        return $this->hourlyMail->sections($this->hourlyMail->collect($potId));
    }

    /** @return array{count: int, profit: float} Items bought and waiting to sell, and the cautious profit expected. */
    public function waiting(int $potId): array
    {
        $holding = $this->hourlyMail->collect($potId)['holding'];
        return ['count' => count($holding), 'profit' => array_sum(array_column($holding, 'cautious_profit'))];
    }

    /** A piece of the page that Live's dashboard shows too: style, chart or chart_script. */
    public function part(string $name, array $data = []): string
    {
        return $this->getLayout()->createBlock(Template::class, '', ['data' => $data])
            ->setTemplate("GhostFrog_EbayShadow::dashboard/$name.phtml")->toHtml();
    }

    /** @param list<array> $tabs From shadows() or oldPots(). */
    public function chartLines(array $tabs): array
    {
        $lines = [];
        foreach ($tabs as $tab) {
            if ($tab['pot_id'] > 0) {
                $lines[] = ['name' => $tab['name'], 'place' => $tab['place'],
                    'days' => $this->report->changeSeries($tab['pot_id'])];
            }
        }
        return $lines;
    }

    /** How a pot stands against its starting money: "Down £19.42 (-3.9%) from £500.00". */
    public function change(array $summary): string
    {
        $start = $summary['starting_capital'];
        $change = round($summary['value'] - $start, 2);
        if (abs($change) < 0.005) {
            return (string)__('Level with its starting %1', $this->money($start));
        }
        return (string)__($change > 0 ? 'Up %1 (%2) from %3' : 'Down %1 (%2) from %3', $this->money(abs($change)),
            ChangeChart::percent($start > 0 ? 100 * $change / $start : 0.0), $this->money($start));
    }

    public function money(?float $value): string
    {
        return $value === null ? '-' : ($value < 0 ? '-£' : '£') . number_format(abs($value), 2);
    }
}
