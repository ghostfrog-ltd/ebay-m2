<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model\Claude;

use Anthropic\Client as Anthropic;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use GhostFrog\Youtube\Model\Config;
use GuzzleHttp\Client as Guzzle;
use RuntimeException;
use Throwable;

/** Asks Claude for an answer in a set shape, optionally letting it search the web first. */
class Client
{
    private const MAX_TOKENS = 20000;
    /** A long search can pause and need resuming. */
    private const MAX_RESUMES = 5;

    public function __construct(private readonly Config $config, private readonly Spend $spend)
    {
    }

    /**
     * @param list<array{media_type: string, data: string, label: string}> $pictures Shown before the question, each after its label.
     * @param int $searches The most web searches allowed, 0 for none.
     * @param string|null $effort low, medium or high, or null for the usual.
     * @return array{answer: array, found: array<string, string>} The answer, and URL => title of every page its
     *     searches returned, so a source can be checked against what was really found.
     * @throws UnavailableException When Claude cannot be asked at all now.
     * @throws RuntimeException When this question failed.
     */
    public function ask(string $purpose, string $system, string $question, array $schema, int $searches = 0,
        array $pictures = [], ?string $effort = null): array
    {
        if (!$this->config->claudeEnabled()) {
            throw new UnavailableException('Claude is switched off or has no API key.');
        }
        if ($this->spend->left() <= 0) {
            throw new UnavailableException(sprintf('This month\'s YouTube budget for Claude ($%.2f) is used up.',
                $this->config->claudeMonthlyBudget()));
        }
        $client = new Anthropic(apiKey: $this->config->claudeKey(), requestOptions: [
            'transporter' => new Guzzle(['timeout' => $this->config->claudeTimeout(), 'connect_timeout' => 10]),
            'maxRetries' => 2,
        ]);
        $shown = [];
        foreach ($pictures as $picture) {
            $shown[] = ['type' => 'text', 'text' => $picture['label']];
            $shown[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $picture['media_type'], 'data' => $picture['data']]];
        }
        $messages = [['role' => 'user', 'content' => $shown === [] ? $question : [...$shown, ['type' => 'text', 'text' => $question]]]];
        $model = $this->config->claudeModel();
        $container = null;
        $input = $output = $used = $read = $written = 0;
        $found = [];
        $error = null;
        try {
            for ($turn = 0; $turn <= self::MAX_RESUMES; $turn++) {
                $message = $client->beta->messages->create(
                    maxTokens: self::MAX_TOKENS,
                    messages: $messages,
                    model: $model,
                    container: $container,
                    // If the model declines, the API retries on a fallback model instead of returning nothing.
                    fallbacks: 'default',
                    outputConfig: ['effort' => $effort ?? $this->config->claudeEffort(),
                        'format' => ['type' => 'json_schema', 'schema' => $schema]],
                    // The same for every question of a kind, so it is cached with the tools; the question comes after.
                    system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
                    tools: $searches > 0 ? [['type' => 'web_search_20260318', 'name' => 'web_search',
                        'max_uses' => $searches, 'user_location' => ['type' => 'approximate', 'country' => 'GB']]] : null,
                    betas: ['server-side-fallback-2026-07-01'],
                );
                $read += (int)$message->usage->cacheReadInputTokens;
                $written += (int)$message->usage->cacheCreationInputTokens;
                $input += $message->usage->inputTokens + (int)$message->usage->cacheReadInputTokens
                    + (int)$message->usage->cacheCreationInputTokens;
                $output += $message->usage->outputTokens;
                $used += (int)($message->usage->serverToolUse?->webSearchRequests ?? 0);
                $container = $message->container?->id ?? $container;
                $found += self::pages($message->content);
                if ($message->stopReason !== 'pause_turn') {
                    return ['answer' => self::answer($message), 'found' => $found];
                }
                $messages[] = ['role' => 'assistant', 'content' => $message->content];
            }
            throw new RuntimeException('Claude was still searching after ' . self::MAX_RESUMES . ' rounds.');
        } catch (AuthenticationException | PermissionDeniedException $exception) {
            $error = 'The Claude API key was rejected: ' . $exception->getMessage();
            throw new UnavailableException($error, 0, $exception);
        } catch (APIStatusException $exception) {
            $error = $exception->getMessage();
            throw self::noCredit((int)$exception->status, $error)
                ? new UnavailableException('The Claude credit has run out until it renews.', 0, $exception)
                : new RuntimeException('Claude API error ' . $exception->status . ': ' . $error, 0, $exception);
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
            throw $exception instanceof RuntimeException ? $exception
                : new RuntimeException('The Claude call failed: ' . $error, 0, $exception);
        } finally {
            $this->spend->record($purpose, $model, $input, $output, $used, $error, $read, $written);
        }
    }

    public static function noCredit(int $status, string $message): bool
    {
        $message = strtolower($message);
        return $status === 402 || str_contains($message, 'credit balance')
            || ($status === 429 && str_contains($message, 'spend limit'));
    }

    private static function answer(object $message): array
    {
        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Claude declined to answer.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('Claude\'s answer was too long and got cut off.');
        }
        // There can be text before a search; the answer is the last text block.
        $text = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text = $block->text;
            }
        }
        $answer = $text === null ? null : json_decode($text, true);
        if (!is_array($answer)) {
            throw new RuntimeException('Claude\'s answer was not in the shape asked for.');
        }
        return $answer;
    }

    /** @return array<string, string> */
    private static function pages(array $content): array
    {
        $pages = [];
        foreach ($content as $block) {
            // A failed search has an error object here instead of a list.
            if ($block->type === 'web_search_tool_result' && is_array($block->content)) {
                foreach ($block->content as $result) {
                    $pages[(string)$result->url] = (string)$result->title;
                }
            }
        }
        return $pages;
    }
}
