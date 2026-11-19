<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/** Calls Google's Gemini API from the server. The API key never reaches the browser. */
final class GeminiClient implements AiClientInterface
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/';

    private Client $http;

    public function __construct(private string $apiKey, private string $model, ?Client $http = null, int $timeoutSeconds = 20)
    {
        $this->http = $http ?? new Client([
            'timeout'         => $timeoutSeconds, // spec: 20 seconds
            'connect_timeout' => 5,
            'http_errors'     => false,
        ]);
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function generate(string $systemPrompt, string $userMessage, array $options = []): array
    {
        $generation = [
            'maxOutputTokens'  => (int) ($options['max_output_tokens'] ?? 2048), // thinking tokens count too
            'responseMimeType' => 'application/json',
        ];
        if (!empty($options['thinking'])) {
            $generation['thinkingConfig'] = ['thinkingLevel' => (string) $options['thinking']];
        }

        $body = [
            'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents'           => [['role' => 'user', 'parts' => [['text' => $userMessage]]]],
            'generationConfig'   => $generation,
        ];

        $response = $this->send($body);

        // If the model rejects the thinking setting, try once more without it.
        if ($response->getStatusCode() === 400 && isset($body['generationConfig']['thinkingConfig'])) {
            unset($body['generationConfig']['thinkingConfig']);
            $response = $this->send($body);
        }

        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();

        if ($status === 429 || $status >= 500) {
            throw new AiUnavailableException("The AI service is busy (HTTP $status).");
        }
        if ($status !== 200) {
            error_log("Gemini answered HTTP $status: " . substr($raw, 0, 300));
            throw new AiUnavailableException("The AI service refused the request (HTTP $status).");
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new AiUnavailableException('The AI service sent an unreadable answer.');
        }

        $text = '';
        foreach (($data['candidates'][0]['content']['parts'] ?? []) as $part) {
            if (!is_array($part) || !empty($part['thought'])) {
                continue; // skip the model's private "thinking" parts
            }
            if (isset($part['text']) && is_string($part['text'])) {
                $text .= $part['text'];
            }
        }

        $usage = $data['usageMetadata'] ?? [];

        return [
            'text'          => $text,
            'input_tokens'  => (int) ($usage['promptTokenCount'] ?? 0),
            'output_tokens' => (int) (($usage['candidatesTokenCount'] ?? 0) + ($usage['thoughtsTokenCount'] ?? 0)),
        ];
    }

    private function send(array $body): \Psr\Http\Message\ResponseInterface
    {
        try {
            return $this->http->request('POST', self::ENDPOINT . rawurlencode($this->model) . ':generateContent', [
                // The key goes in a header, never in the URL, so it cannot show up in logs or error messages.
                'headers' => ['x-goog-api-key' => $this->apiKey, 'Content-Type' => 'application/json'],
                'json'    => $body,
            ]);
        } catch (GuzzleException $e) {
            throw new AiUnavailableException('Cannot reach the AI service.', 0, $e);
        }
    }
}