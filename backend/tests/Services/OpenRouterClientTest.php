<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\AiUnavailableException;
use CodeLingo\Services\Ai\OpenRouterClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class OpenRouterClientTest extends TestCase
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
    private function client(array $responses, string $model = 'vendor/model:free'): OpenRouterClient
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new OpenRouterClient('secret-key', $model, new Client(['handler' => $stack, 'http_errors' => false]), 20, 'http://localhost:5173');
    }

    private function ok(string $content = '{"hint":"x"}'): Response
    {
        return new Response(200, [], json_encode([
            'choices' => [['message' => ['content' => $content]]],
            'usage'   => ['prompt_tokens' => 120, 'completion_tokens' => 45],
        ]));
    }

    public function testReturnsTheTextAndTokens(): void
    {
        $out = $this->client([$this->ok()])->generate('system', 'user');

        $this->assertSame('{"hint":"x"}', $out['text']);
        $this->assertSame(120, $out['input_tokens']);
        $this->assertSame(45, $out['output_tokens']);
    }

    public function testSendsTheKeyInAHeaderAndAsksForJson(): void
    {
        $this->client([$this->ok()])->generate('the system prompt', 'the user message');

        $request = $this->history[0]['request'];
        $sent = json_decode((string) $request->getBody(), true);

        $this->assertSame('Bearer secret-key', $request->getHeaderLine('Authorization'));
        $this->assertStringNotContainsString('secret-key', (string) $request->getUri());
        $this->assertSame('vendor/model:free', $sent['model']);
        $this->assertSame('system', $sent['messages'][0]['role']);
        $this->assertSame('the system prompt', $sent['messages'][0]['content']);
        $this->assertSame('user', $sent['messages'][1]['role']);
        $this->assertSame('json_object', $sent['response_format']['type']);
    }

    public function testRetriesWithoutJsonModeIfTheModelRejectsIt(): void
    {
        $client = $this->client([new Response(400, [], '{"error":{"message":"unsupported"}}'), $this->ok('{"hint":"y"}')]);

        $out = $client->generate('s', 'u');

        $this->assertSame('{"hint":"y"}', $out['text']);
        $this->assertCount(2, $this->history);
        $second = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertArrayNotHasKey('response_format', $second);
    }

    public function testBusyOrBrokenAnswersBecomeUnavailable(): void
    {
        foreach ([401, 402, 404, 429, 500, 503] as $status) {
            try {
                $this->client([new Response($status, [], '{"error":{"message":"nope"}}')])->generate('s', 'u');
                $this->fail("Expected AiUnavailableException for HTTP $status");
            } catch (AiUnavailableException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAnErrorInsideAnOkAnswerIsUnavailableToo(): void
    {
        $this->expectException(AiUnavailableException::class);

        $this->client([new Response(200, [], '{"error":{"message":"provider failed"}}')])->generate('s', 'u');
    }

    public function testLongModelNamesAreCutForTheLog(): void
    {
        $this->assertSame(64, mb_strlen($this->client([], str_repeat('a', 100))->model()));
    }
}