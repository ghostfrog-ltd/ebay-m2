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
 * Emails once when the Anthropic API rejects the key or the credit runs out, and arms again after the next call
 * that works, so a dead key means one email, not one per bid.
 */
class KeyAlert
{
    public const SENT_FLAG = 'ghostfrog_ebayshadow_claude_key_alerted';
    public const CREDIT_FLAG = 'ghostfrog_ebayshadow_claude_credit_alerted';

    /** What stops while Claude cannot answer. Live never picks without it; Shadow has a setting for that. */
    private const EFFECT = 'Until this is fixed, Live Trading sends you nothing new to bid on, and Shadow only bids '
        . 'on what Claude has already checked (unless it is set to bid without an answer).';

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
        $this->alert(self::SENT_FLAG, 'Claude API key stopped working', [
            'The Anthropic API rejected the key used for Claude\'s second opinion.',
            self::EFFECT,
            'Error: ' . $error,
            'Create a new key at platform.claude.com (in the Console organisation linked to your Max plan) and '
                . 'paste it into Stores → Configuration → GhostFrog → Shadow Trading → Claude Second Opinion.',
        ]);
    }

    public function outOfCredit(string $error): void
    {
        $this->alert(self::CREDIT_FLAG, 'Claude API credit has run out', [
            'Claude can no longer check listings, because the API credit has run out.',
            self::EFFECT,
            'Error: ' . $error,
            'The free credit in your plan comes back each month: see Billing at platform.claude.com. To make it last '
                . 'longer, set Questions per Day under Stores → Configuration → GhostFrog → Shadow '
                . 'Trading → Claude Second Opinion.',
        ]);
    }

    /** @param list<string> $lines */
    private function alert(string $flag, string $subject, array $lines): void
    {
        if ($this->flags->getFlagData($flag)) {
            return;
        }
        $recipients = $this->emails->recipients();
        if ($recipients === []) {
            $this->logger->warning("GhostFrog shadow: $subject and no email recipients set.");
            return;
        }
        $lines[] = 'You will not get this email again until a call has worked.';
        try {
            $this->send($recipients, $subject,
                $this->format->page(implode('', array_map(
                    fn (string $line): string => '<p style="font-size:14px">' . $this->format->e($line) . '</p>',
                    $lines))),
                implode("\n\n", $lines) . "\n");
            $this->flags->saveFlag($flag, 1);
        } catch (Throwable $mailError) {
            $this->logger->warning('GhostFrog shadow: could not email that Claude stopped answering.', [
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
        foreach ([self::SENT_FLAG, self::CREDIT_FLAG] as $flag) {
            if ($this->flags->getFlagData($flag)) {
                $this->flags->deleteFlag($flag);
            }
        }
    }
}
