<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Unit;

use Anthropic\Client;
use Catlyn\AiAssistantBundle\Llm\AnthropicModel;
use Catlyn\AiAssistantBundle\Llm\ModelException;
use Catlyn\AiAssistantBundle\Llm\ModelReply;
use Catlyn\AiAssistantBundle\Llm\OpenAiCompatibleModel;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ModelTest extends TestCase
{
    /** @param list<Response> $responses */
    private function claude(array $responses, array &$history, bool $fallbacks = false): AnthropicModel
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($history));
        $client = new Client(apiKey: 'test-key', baseUrl: 'http://claude.test', requestOptions: ['transporter' => new Guzzle(['handler' => $stack]), 'maxRetries' => 0]);

        return new AnthropicModel($client, 'claude-opus-5-5', 'medium', $fallbacks);
    }

    private static function message(array $content, string $stop): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_' . bin2hex(random_bytes(4)),
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => $content,
            'stop_reason' => $stop,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 120, 'output_tokens' => 30],
        ]));
    }

    public function testClaudeToolRoundTrip(): void
    {
        $history = [];
        $model = $this->claude([
            self::message([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'search_objects', 'input' => ['class' => 'Product', 'filters' => [['field' => 'gtin', 'value' => '444555']]]]], 'tool_use'),
            self::message([['type' => 'text', 'text' => 'Found one.']], 'end_turn'),
        ], $history);

        $session = $model->open('System text', [['name' => 'search_objects', 'description' => 'Search', 'schema' => ['type' => 'object', 'properties' => ['class' => ['type' => 'string']]]]], [], 'Find gtin 444555');
        $first = $session->send();
        self::assertSame(ModelReply::TOOL_USE, $first->stopReason);
        self::assertSame('search_objects', $first->toolCalls[0]->name);
        self::assertSame('444555', $first->toolCalls[0]->input['filters'][0]['value']);
        self::assertSame(120, $first->inputTokens);

        $session->addToolResults([['id' => 'toolu_1', 'content' => '{"total":1}', 'isError' => false]]);
        $second = $session->send();
        self::assertSame('Found one.', $second->text);
        self::assertSame(ModelReply::END, $second->stopReason);

        $body = json_decode((string) $history[1]['request']->getBody(), true);
        self::assertSame('claude-opus-5-5', $body['model']);
        self::assertSame(['effort' => 'medium'], $body['output_config']);
        self::assertArrayNotHasKey('thinking', $body);
        self::assertSame('search_objects', $body['tools'][0]['name']);
        self::assertArrayHasKey('input_schema', $body['tools'][0]);
        self::assertSame('ephemeral', $body['system'][0]['cache_control']['type']);
        self::assertCount(3, $body['messages']);
        self::assertSame('tool_use', $body['messages'][1]['content'][0]['type']);
        self::assertSame('tool_result', $body['messages'][2]['content'][0]['type']);
        self::assertSame('toolu_1', $body['messages'][2]['content'][0]['tool_use_id']);
    }

    public function testClaudeFallbackBeta(): void
    {
        $history = [];
        $model = $this->claude([self::message([['type' => 'text', 'text' => 'OK']], 'end_turn')], $history, true);
        self::assertSame('OK', $model->open('s', [], [], 'ping')->send()->text);
        $request = $history[0]['request'];
        self::assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        self::assertSame('default', json_decode((string) $request->getBody(), true)['fallbacks']);
    }

    public function testClaudeErrorsBecomeReadable(): void
    {
        $history = [];
        $model = $this->claude([new Response(401, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"authentication_error","message":"invalid x-api-key"}}')], $history);
        $this->expectException(ModelException::class);
        $this->expectExceptionMessage('did not accept the API key');
        $model->open('s', [], [], 'ping')->send();
    }

    public function testClaudeRefusal(): void
    {
        $history = [];
        $model = $this->claude([self::message([], 'refusal')], $history);
        self::assertSame(ModelReply::REFUSAL, $model->open('s', [], [], 'x')->send()->stopReason);
    }

    public function testOpenAiCompatibleToolCalls(): void
    {
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests) {
            $requests[] = json_decode($options['body'], true);
            if (\count($requests) === 1) {
                return new MockResponse(json_encode(['choices' => [['finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'content' => null,
                    'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'get_object', 'arguments' => '{"id": 11}']]]]]],
                    'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 5]]));
            }

            return new MockResponse(json_encode(['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'It is the Trail Runner.']]], 'usage' => ['prompt_tokens' => 60, 'completion_tokens' => 8]]));
        });
        $model = new OpenAiCompatibleModel($http, 'key', 'gpt-test', 'http://llm.test/v1');
        $session = $model->open('System', [['name' => 'get_object', 'description' => 'Get', 'schema' => ['type' => 'object']]], [['role' => 'user', 'text' => 'hi'], ['role' => 'assistant', 'text' => 'hello']], 'Show 11');

        $first = $session->send();
        self::assertSame(ModelReply::TOOL_USE, $first->stopReason);
        self::assertSame(['id' => 11], $first->toolCalls[0]->input);
        $session->addToolResults([['id' => 'call_1', 'content' => '{"id":11}', 'isError' => false]]);
        self::assertSame('It is the Trail Runner.', $session->send()->text);

        self::assertSame('system', $requests[0]['messages'][0]['role']);
        self::assertSame('function', $requests[0]['tools'][0]['type']);
        $last = end($requests[1]['messages']);
        self::assertSame('tool', $last['role']);
        self::assertSame('call_1', $last['tool_call_id']);
    }
}
