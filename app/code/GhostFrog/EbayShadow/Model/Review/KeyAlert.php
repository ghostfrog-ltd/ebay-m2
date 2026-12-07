<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use GhostFrog\Ebay\Model\HotPicks\Mailer;
use GhostFrog\EbayShadow\Model\Email\EmailSettings;
use GhostFrog\EbayShadow\Model\Email\Format;
use Magento\Framework\FlagManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Emails once when the Anthropic API rejects the key, and arms again after the next call that works,
 * so a dead key means one email, not one per bid.
 */
class KeyAlert
{
    public const SENT_FLAG = 'ghostfrog_ebayshadow_claude_key_alerted';

    public function __construct(
        private readonly EmailSettings $emails,
        private readonly Mailer $mailer,
        private readonly Format $format,
        private readonly FlagManager $flags,
        private readonly LoggerInterface $logger
    ) {
    }

    public function rejected(string $error): void
    {
        if ($this->flags->getFlagData(self::SENT_FLAG)) {
            return;
        }
        $recipients = $this->emails->recipients();
        if ($recipients === []) {
            $this->logger->warning('GhostFrog shadow: Claude API key rejected and no email recipients set.');
            return;
        }
        $lines = [
            'The Anthropic API rejected the key Shadow uses for Claude\'s second opinion, so bids are going '
                . 'ahead without it.',
            'Error: ' . $error,
            'Create a new key at platform.claude.com (in the Console organisation linked to your Max plan) and '
                . 'paste it into Stores → Configuration → GhostFrog → Shadow Trading → Claude Second Opinion.',
            'You will not get this email again until a call has worked.',
        ];
        try {
            $this->send($recipients, 'Shadow: Claude API key stopped working',
                $this->format->page(implode('', array_map(
                    fn (string $line): string => '<p style="font-size:14px">' . $this->format->e($line) . '</p>',
                    $lines))),
                implode("\n\n", $lines) . "\n");
            $this->flags->saveFlag(self::SENT_FLAG, 1);
        } catch (Throwable $mailError) {
            $this->logger->warning('GhostFrog shadow: could not email about the Claude API key.', [
                'error' => $mailError->getMessage(),
            ]);
        }
    }

    protected function send(array $to, string $subject, string $html, string $text): void
    {
        $this->mailer->send($to, $subject, $html, $text);
    }

    public function working(): void
    {
        if ($this->flags->getFlagData(self::SENT_FLAG)) {
            $this->flags->deleteFlag(self::SENT_FLAG);
        }
    }
}
