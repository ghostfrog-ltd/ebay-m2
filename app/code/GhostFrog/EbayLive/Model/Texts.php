<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model;

use Magento\Framework\HTTP\Client\CurlFactory;
use Throwable;

/** Texts you through the helper on the Mac, which sends them as iMessages and decides who gets them: mac/README.md. */
class Texts
{
    /** Longer than the helper gives Messages, so a text it is still sending is not sent again. */
    private const SEND_SECONDS = 25;
    private const CHECK_SECONDS = 2;

    public function __construct(private readonly Settings $settings, private readonly CurlFactory $clients)
    {
    }

    /** @return bool True when Messages took it. */
    public function send(string $text): bool
    {
        return ($this->ask(self::SEND_SECONDS, $text)['ok'] ?? false) === true;
    }

    /** What stops texts getting through, in words, or null when nothing does or they are off. */
    public function problem(): ?string
    {
        if (!$this->settings->textPicks()) {
            return null;
        }
        $answer = $this->ask(self::CHECK_SECONDS);
        return match (true) {
            $answer === null => 'The text helper on your Mac is not answering, so picks are not being texted to you.',
            !empty($answer['last_error']) => "The last text to you did not go: {$answer['last_error']}.",
            default => null,
        };
    }

    /** Posts a text, or with none asks how the helper is. Null when it does not answer. */
    private function ask(int $seconds, ?string $text = null): ?array
    {
        try {
            $client = $this->clients->create();
            $client->setTimeout($seconds);
            $client->setHeaders(['Content-Type' => 'application/json', 'X-GhostFrog-Live' => '1']);
            $text === null ? $client->get($this->settings->textHelperUrl())
                : $client->post($this->settings->textHelperUrl(),
                    json_encode(['text' => $text], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
            $answer = json_decode((string)$client->getBody(), true);
            return is_array($answer) ? $answer : null;
        } catch (Throwable) {
            return null;
        }
    }
}
