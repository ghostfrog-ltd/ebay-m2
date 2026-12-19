<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model;

use GhostFrog\EbayShadow\Model\Config\Settings as ShadowSettings;
use GhostFrog\EbayShadow\Model\Review\ReviewSettings;
use GhostFrog\EbayShadow\Model\Shadows;

/** How Live chooses: the settings of the Shadow it follows, tightened by Live's own limits. */
class Trader
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ShadowSettings $shadowSettings,
        private readonly ReviewSettings $review,
        private readonly Shadows $shadows
    ) {
    }

    /** The Shadow Live follows, as Shadows::all() gives it, or null when it uses the main settings. */
    public function followed(): ?array
    {
        $id = $this->settings->followsShadow();
        foreach ($id === null ? [] : $this->shadows->all() as $shadow) {
            if ((int)$shadow['shadow_id'] === $id) {
                return $shadow;
            }
        }
        return null;
    }

    /** @param float $value What the pot is worth now. @return array The settings Decisions::evaluate() and choose() take. */
    public function settings(float $value): array
    {
        $settings = $this->review->apply($this->shadowSettings->resolve($this->followed()['settings'] ?? null));
        $settings['capital/max_item_percent'] = self::itemPercent($settings['capital/max_item_percent'],
            $this->settings->maxCost(), $value);
        // With real money, no answer from Claude always means no bid.
        $settings['claude/bid_without_answer'] = false;
        return $settings + ['shadow/shadow_id' => 0, 'shadow/name' => 'Live', 'pot/pot_id' => 0, 'pot/name' => 'Live',
            'pot/starting_capital' => $this->settings->startingMoney(), 'pot/value' => $value];
    }

    /** Claude must be able to check every pick: real money is never spent on Shadow's view alone. */
    public function claudeChecks(): bool
    {
        return $this->review->apply($this->shadowSettings->resolve($this->followed()['settings'] ?? null))['claude/must_agree'];
    }

    /** The lower of the share of the pot one item may take and the most it may cost, as a share of the pot. */
    public static function itemPercent(float $percent, float $maxCost, float $value): float
    {
        return $maxCost > 0 && $value > 0 ? min($percent, 100 * $maxCost / $value) : $percent;
    }
}
