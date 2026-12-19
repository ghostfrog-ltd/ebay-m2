<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model;

use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\Config\Source\PotStatus;
use Magento\Framework\Phrase;

/** Whether a Shadow is trading, and if not, why. */
class ShadowState
{
    public function __construct(private readonly Settings $settings)
    {
    }

    /**
     * Why a Shadow is not trading, or null when it is. The same tests as Shadows::active() and the decision run.
     *
     * @param array $shadow With mode, pot_id, pot_status and pot_start, as Shadows::all() gives it.
     */
    private function stoppedBy(array $shadow): ?Phrase
    {
        return match (true) {
            !$this->settings->isActive() => __('Stopped: the main Mode setting is off'),
            $shadow['mode'] !== Settings::MODE_SHADOW => __('Off'),
            empty($shadow['pot_id']) => __('Waiting: no pot chosen'),
            $shadow['pot_status'] !== PotStatus::RUNNING => __('Waiting: its pot is %1', $shadow['pot_status']),
            $shadow['pot_start'] > gmdate('Y-m-d H:i:s') => __('Waiting for its pot\'s start date'),
            default => null,
        };
    }

    public function describe(array $shadow): Phrase
    {
        return $this->stoppedBy($shadow) ?? __('Trading');
    }

    public function isTrading(array $shadow): bool
    {
        return $this->stoppedBy($shadow) === null;
    }
}
