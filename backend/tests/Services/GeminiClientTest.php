<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\AiUnavailableException;
use CodeLingo\Services\Ai\GeminiClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class GeminiClientTest extends TestCase
{
    /** @var list<array<string,mixed>> */
    private array $history = [];

    private string|false $oldErrorLog = '';

    protected function setUp(): void
    {
        $this->oldErrorLog = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->oldErrorLog);
    }

    /** @param list<Response> $responses */
    private function client(array $responses): GeminiClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new GeminiClient('secret-key', 'gemini-test', new Client(['handler' => $stack, 'http_errors' => false]));
    }

    public function testReturnsTheTextAndSkipsThinkingParts(): void
    {
        $body = json_encode([
            'candidates'    => [['content' => ['parts' => [['text' => 'private thoughts', 'thought' => true], ['text' => '{"hint":"x"}']]]]],
            'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 40, 'thoughtsTokenCount' => 60],
        ]);
        $client = $this->client([new Response(200, [], $body)]);

        $out = $client->generate('system', 'user', ['thinking' => 'low']);

        $this->assertSame('{"hint":"x"}', $out['text']);
        $this->assertSame(100, $out['input_tokens']);
        $this->assertSame(100, $out['output_tokens']); // answer + thinking tokens
    }

    public function testTheKeyTravelsInAHeaderNeverInTheUrl(): void
    {
        $client = $this->client([new Response(200, [], '{"candidates":[{"content":{"parts":[{"text":"{}"}]}}]}')]);
        $client->generate('the system prompt', 'the user message', ['thinking' => 'low']);

        $request = $this->history[0]['request'];
        $sent = json_decode((string) $request->getBody(), true);

        $this->assertSame('secret-key', $request->getHeaderLine('x-goog-api-key'));
        $this->assertStringNotContainsString('secret-key', (string) $request->getUri());
        $this->assertStringContainsString('gemini-test:generateContent', (string) $request->getUri());
        $this->assertSame('the system prompt', $sent['system_instruction']['parts'][0]['text']);
        $this->assertSame('the user message', $sent['contents'][0]['parts'][0]['text']);
        $this->assertSame('application/json', $sent['generationConfig']['responseMimeType']);
        $this->assertSame('low', $sent['generationConfig']['thinkingConfig']['thinkingLevel']);
    }

    public function testRetriesWithoutThinkingIfTheModelRejectsIt(): void
    {
        $ok = json_encode(['candidates' => [['content' => ['parts' => [['text' => '{"hint":"y"}']]]]]]);
        $client = $this->client([new Response(400, [], '{"error":{"message":"bad field"}}'), new Response(200, [], $ok)]);

        $out = $client->generate('s', 'u', ['thinking' => 'low']);

        $this->assertSame('{"hint":"y"}', $out['text']);
        $this->assertCount(2, $this->history);
        $second = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertArrayNotHasKey('thinkingConfig', $second['generationConfig']);
    }

    public function testBusyAndBrokenAnswersBecomeUnavailable(): void
    {
        foreach ([429, 500, 503, 401, 404] as $status) {
            $client = $this->client([new Response($status, [], '{"error":{"message":"nope"}}')]);

            try {
                $client->generate('s', 'u');
                $this->fail("Expected AiUnavailableException for HTTP $status");
            } catch (AiUnavailableException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testNonJsonAnswersBecomeUnavailable(): void
    {
        $this->expectException(AiUnavailableException::class);

        $this->client([new Response(200, [], 'not json')])->generate('s', 'u');
    }
}