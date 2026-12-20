<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Model\Review;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use GuzzleHttp\Client as Guzzle;
use RuntimeException;

/**
 * Asks Claude one question through the Anthropic API and returns its JSON answer as text.
 *
 * Runs on the Console organisation's prepaid credit. A used-up credit and a rejected key each get their own
 * exception, so the answer can be stored as that and the key problem emailed.
 */
class ClaudeClient
{
    public function __construct(private readonly ReviewSettings $settings)
    {
    }

    /**
     * @param list<array{media_type: string, data: string}> $photos Base64 photos, sent before the question.
     * @param bool $webSearch Let Claude search the web (for current part prices).
     * @return array{text: string, model: string, input_tokens: int, output_tokens: int, cache_read_tokens: int,
     *     cache_write_tokens: int, web_searches: int} input_tokens is the whole question, the cached part included.
     * @throws KeyRejectedException When the key is expired, revoked or wrong.
     * @throws NoCreditException When the credit has run out or a spend limit is reached.
     * @throws RuntimeException On any other failure.
     */
    public function ask(string $system, string $question, array $schema, array $photos = [],
        bool $webSearch = false): array
    {
        $content = array_map(static fn (array $photo): array => [
            'type' => 'image',
            'source' => ['type' => 'base64', 'media_type' => $photo['media_type'], 'data' => $photo['data']],
        ], $photos);
        $content[] = ['type' => 'text', 'text' => $question];
        $client = new Client(apiKey: $this->settings->apiKey(), requestOptions: [
            'transporter' => new Guzzle(['timeout' => $this->settings->timeout(), 'connect_timeout' => 10]),
            'maxRetries' => 2,
        ]);
        try {
            $message = $client->beta->messages->create(
                maxTokens: 16000,
                messages: [['role' => 'user', 'content' => $content]],
                model: $this->settings->model(),
                // If the model declines, the API retries on a fallback model instead of returning nothing.
                fallbacks: 'default',
                outputConfig: [
                    'effort' => $this->settings->effort(),
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                // The instructions and, before them, the tools and answer schema are the same for every listing of a
                // kind, so they are cached; the listing comes after. An hour, as questions are often 5 to 60 minutes apart.
                system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral', 'ttl' => '1h']]],
                tools: $webSearch ? [[
                    'type' => 'web_search_20260209', 'name' => 'web_search', 'max_uses' => 3,
                    'user_location' => ['type' => 'approximate', 'country' => 'GB'],
                ]] : null,
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AuthenticationException | PermissionDeniedException $error) {
            throw new KeyRejectedException('API key rejected (' . ($error->status ?? '?') . '): '
                . $error->getMessage(), 0, $error);
        } catch (PaymentRequiredException $error) {
            throw new NoCreditException($error->getMessage(), 0, $error);
        } catch (APIStatusException $error) {
            if (self::isNoCredit($error->status, $error->getMessage())) {
                throw new NoCreditException($error->getMessage(), 0, $error);
            }
            throw new RuntimeException('Claude API error ' . ($error->status ?? '?') . ': ' . $error->getMessage(),
                0, $error);
        } catch (\Throwable $error) {
            throw new RuntimeException('Claude API call failed: ' . $error->getMessage(), 0, $error);
        }

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Claude declined to answer.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('Claude ran out of output tokens.');
        }
        // With web search there can be text before the searches; the answer is the last text block.
        $text = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text = $block->text;
            }
        }
        if ($text === null) {
            throw new RuntimeException('Claude returned no text.');
        }
        $usage = $message->usage;
        $read = (int)$usage->cacheReadInputTokens;
        $written = (int)$usage->cacheCreationInputTokens;
        return [
            'text' => $text,
            'model' => $message->model,
            'input_tokens' => $usage->inputTokens + $read + $written,
            'output_tokens' => $usage->outputTokens,
            'cache_read_tokens' => $read,
            'cache_write_tokens' => $written,
            'web_searches' => (int)($usage->serverToolUse?->webSearchRequests ?? 0),
        ];
    }

    /** Out of credit shows as "credit balance is too low"; a spend limit as a 429 with that wording. */
    public static function isNoCredit(?int $status, string $message): bool
    {
        $message = strtolower($message);
        return $status === 402 || str_contains($message, 'credit balance')
            || ($status === 429 && str_contains($message, 'spend limit'));
    }
}
