<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\HotPicks;

use Magento\Framework\App\Config\ScopeConfigInterface;
use RuntimeException;
use Symfony\Component\Mailer\Mailer as SymfonyMailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Sends mail through the SMTP server set under Ebay → Email Alerts. */
final class Mailer
{
    private const PREFIX = 'ghostfrog_ebay/email/';

    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    /** @param string[] $to */
    public function send(array $to, string $subject, string $html, string $text): void
    {
        $host = trim((string)$this->config->getValue(self::PREFIX . 'alert_smtp_host'));
        $from = trim((string)$this->config->getValue(self::PREFIX . 'alert_from'));
        if ($host === '' || $from === '' || $to === []) {
            throw new RuntimeException('Hot Picks email needs an SMTP host, a sender and a recipient.');
        }
        $port = (int)$this->config->getValue(self::PREFIX . 'alert_smtp_port') ?: 587;
        // Port 465 is TLS from the first byte; other ports upgrade with STARTTLS when the server offers it.
        $transport = new EsmtpTransport($host, $port, $port === 465);
        $user = (string)$this->config->getValue(self::PREFIX . 'alert_smtp_user');
        if ($user !== '') {
            $transport->setUsername($user);
            $transport->setPassword((string)$this->config->getValue(self::PREFIX . 'alert_smtp_pass'));
        }
        $email = (new Email())
            ->from(new Address($from, 'GhostFrog'))
            ->to(...$to)
            ->subject($subject)
            ->html($html)
            ->text($text);
        (new SymfonyMailer($transport))->send($email);
    }
}
