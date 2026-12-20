<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model;

use GhostFrog\Ebay\Api\SlackInterface;
use GhostFrog\EbayShadow\Model\Email\EmailSettings;

/** Shadow messages through core's Slack webhook. Every message says it is simulated. None go with messages off. */
class Alerts
{
    public function __construct(private readonly SlackInterface $slack, private readonly EmailSettings $settings)
    {
    }

    public function buy(string $shadow, array $buy): void
    {
        if (!$this->available()) {
            return;
        }
        $buyNow = ($buy['sale_type'] ?? 'auction') === 'bin';
        $this->slack->sendText(implode("\n", [
            $buyNow ? sprintf('[SHADOW, simulated, no real buy] %s bought it now', $shadow)
                : sprintf('[SHADOW, simulated, no real bid] %s placed a max bid', $shadow),
            (string)$buy['title'],
            $buyNow ? sprintf('Buy It Now £%.2f', $buy['max_bid'])
                : sprintf('Max bid £%.2f, current £%.2f, ends %s UTC', $buy['max_bid'], $buy['price_current'], $buy['end_time']),
            sprintf('Predicted resale £%.2f, cautious profit £%.2f, ROI %.1f%%, score %.5f',
                $buy['predicted_resale'], $buy['cautious_profit'], $buy['roi_percent'], $buy['score']),
        ]));
    }

    public function summary(string $text): bool
    {
        return $this->available() && $this->slack->sendText("[SHADOW, simulated]\n" . $text);
    }

    private function available(): bool
    {
        return $this->settings->messagesEnabled() && $this->slack->available();
    }
}
