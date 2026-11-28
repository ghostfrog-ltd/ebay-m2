<?php

declare(strict_types=1);

namespace GhostFrog\EbayInsights\Block\Adminhtml\Demand;

use GhostFrog\EbayInsights\Model\Demand\Builder;
use GhostFrog\EbayInsights\Model\Demand\Score;
use GhostFrog\EbayInsights\Model\State;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/** "Last rebuilt at" and rebuild state above the grid. */
class Status extends Template
{
    protected $_template = 'GhostFrog_EbayInsights::demand/status.phtml';

    public function __construct(
        Context $context,
        private readonly State $state,
        private readonly TimezoneInterface $timezone,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function lastRebuilt(): ?string
    {
        return $this->local($this->state->get(State::REBUILT_AT));
    }

    public function rows(): ?string
    {
        return $this->state->get(State::ROWS);
    }

    public function seconds(): ?string
    {
        return $this->state->get(State::SECONDS);
    }

    public function pending(): bool
    {
        return $this->state->rebuildPending();
    }

    public function running(): bool
    {
        $started = $this->state->get(State::STARTED_AT);
        return $started !== null && $started > (string)$this->state->get(State::REBUILT_AT)
            && $this->state->get(State::ERROR) === null;
    }

    public function error(): ?string
    {
        return $this->state->get(State::ERROR);
    }

    public function windowDays(): int
    {
        return Builder::WINDOW_DAYS;
    }

    public function scoreFormula(): string
    {
        return Score::DESCRIPTION;
    }

    private function local(?string $utc): ?string
    {
        if ($utc === null) {
            return null;
        }
        return $this->timezone->formatDateTime(new \DateTime($utc, new \DateTimeZone('UTC')),
            \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT);
    }
}
