<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;

/** Talks to OpenRouter: one API key, many models. Used as a backup (or main) AI. */
final class OpenRouterClient implements AiClientInterface
{
    private const ENDPOINT = 'https://openrouter.ai/api/v1/chat/completions';

    private Client $http;

    public function __construct(
        private string $apiKey,
        private string $model,
        ?Client $http = null,
        int $timeoutSeconds = 20,
        private string $siteUrl = ''
    ) {
        $this->http = $http ?? new Client([
            'timeout'         => $timeoutSeconds,
            'connect_timeout' => 5,
            'http_errors'     => false,
        ]);
    }

    public function isConfigured(): bool
    {
        return true;
    }

    /** Model ids can be long; the log column holds 64 characters. */
    public function model(): string
    {
        return mb_substr($this->model, 0, 64);
    }

    public function generate(string $systemPrompt, string $userMessage, array $options = []): array
    {
        $body = [
            'model'           => $this->model,
            'messages'        => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userMessage],
            ],
            'max_tokens'      => (int) ($options['max_output_tokens'] ?? 2048),
            'temperature'     => 0.5,
            'response_format' => ['type' => 'json_object'],
        ];

        $response = $this->send($body);

        // Some models do not support JSON mode: try once more without it (our validator still checks the answer).
        if ($response->getStatusCode() === 400 && isset($body['response_format'])) {
            unset($body['response_format']);
            $response = $this->send($body);
        }

        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();

        if ($status === 408 || $status === 429 || $status >= 500) {
            throw new AiUnavailableException("The backup AI service is busy (HTTP $status).");
        }
        if ($status !== 200) {
            error_log("OpenRouter answered HTTP $status: " . substr($raw, 0, 300));
            throw new AiUnavailableException("The backup AI service refused the request (HTTP $status).");
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new AiUnavailableException('The backup AI service sent an unreadable answer.');
        }
        if (isset($data['error'])) {
            error_log('OpenRouter reported an error: ' . substr((string) json_encode($data['error']), 0, 300));
            throw new AiUnavailableException('The backup AI service reported an error.');
        }

        $content = $data['choices'][0]['message']['content'] ?? '';

        return [
            'text'          => is_string($content) ? $content : '',
            'input_tokens'  => (int) ($data['usage']['prompt_tokens'] ?? 0),
            'output_tokens' => (int) ($data['usage']['completion_tokens'] ?? 0),
        ];
    }

    private function send(array $body): ResponseInterface
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey, // the key travels in a header, never in the URL
            'Content-Type'  => 'application/json',
            'X-Title'       => 'CodeLingo',
        ];
        if ($this->siteUrl !== '') {
            $headers['HTTP-Referer'] = $this->siteUrl;
        }

        try {
            return $this->http->request('POST', self::ENDPOINT, ['headers' => $headers, 'json' => $body]);
        } catch (GuzzleException $e) {
            throw new AiUnavailableException('Cannot reach the backup AI service.', 0, $e);
        }
    }
}