<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Unit;

use Catlyn\AiAssistantBundle\Agent\Assistant;
use Catlyn\AiAssistantBundle\Audit\AuditLog;
use Catlyn\AiAssistantBundle\Exception\AssistantException;
use Catlyn\AiAssistantBundle\Llm\ModelReply;
use Catlyn\AiAssistantBundle\Llm\ToolCall;
use Catlyn\AiAssistantBundle\Tests\Support\Fixtures;
use Catlyn\AiAssistantBundle\Tests\Support\ScriptedModel;
use PHPUnit\Framework\TestCase;

final class AssistantTest extends TestCase
{
    public function testFindsProductByGtin(): void
    {
        $f = new Fixtures();
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'search_objects', ['class' => 'Product', 'filters' => [['field' => 'gtin', 'op' => 'eq', 'value' => '444555']]])], ModelReply::TOOL_USE, 900, 40),
            new ModelReply('Found it: **Trail Runner**.', [], ModelReply::END, 1000, 20),
        ]);

        $reply = $f->assistant()->chat($f->actor(), 'Find a product with gtin 444555')->toArray();

        self::assertSame('Found it: **Trail Runner**.', $reply['text']);
        self::assertSame('table', $reply['displays'][0]['type']);
        self::assertSame(1, $reply['displays'][0]['total']);
        self::assertSame(11, $reply['displays'][0]['rows'][0]['id']);
        self::assertSame(['input' => 1900, 'output' => 60], $reply['usage']);
        self::assertFalse($f->model->toolResults[0][0]['isError']);
        self::assertCount(1, $f->auditRows(AuditLog::READ));
        self::assertSame(1900, (int) $f->auditRows(AuditLog::CHAT)[0]['tokens_in']);
    }

    public function testHiddenFieldsNeverReachTheModel(): void
    {
        $f = new Fixtures(['policy' => ['hiddenFields' => ['costPrice']]]);
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'get_object', ['id' => 11])], ModelReply::TOOL_USE),
            new ModelReply('Here it is.', [], ModelReply::END),
        ]);
        $reply = $f->assistant()->chat($f->actor(), 'Show product 11')->toArray();

        self::assertStringNotContainsString('costPrice', $f->model->toolResults[0][0]['content']);
        self::assertArrayNotHasKey('costPrice', $reply['displays'][0]['object']['values']);
        self::assertStringNotContainsString('costPrice', $f->model->system);
    }

    public function testCreateWaitsForConfirmation(): void
    {
        $f = new Fixtures();
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'create_object', ['class' => 'Product', 'folder' => '/Products/Shoes', 'values' => ['name' => 'Peak Hiker', 'gtin' => '123123', 'price' => '149,00', 'color' => 'Red']])], ModelReply::TOOL_USE),
            new ModelReply('I prepared the new product. Check it and confirm.', [], ModelReply::END),
        ]);
        $count = \count($f->catalog->objects);

        $reply = $f->assistant()->chat($f->actor(), 'Create a product: Peak Hiker, GTIN 123123, price 149,00, red')->toArray();

        self::assertCount($count, $f->catalog->objects, 'nothing may be saved before confirmation');
        $display = $reply['displays'][0];
        self::assertSame('pending', $display['type']);
        self::assertSame('pending', $display['action']['status']);
        self::assertSame('Create Product', $display['action']['preview']['title']);
        $labels = array_column($display['action']['preview']['changes'], 'after', 'label');
        self::assertSame('Peak Hiker', $labels['Key']);
        self::assertSame('No', $labels['Published']);

        $result = $f->executor()->confirm($display['action']['id'], $f->actor());
        self::assertSame('done', $result['status']);
        $created = end($f->catalog->objects);
        self::assertSame('/Products/Shoes/Peak Hiker', $created['path']);
        self::assertSame(149.0, $created['values']['price']);
        self::assertSame('red', $created['values']['color']);
        self::assertFalse($created['published']);
    }

    public function testBlockedToolIsRefusedAndLogged(): void
    {
        $f = new Fixtures();
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'delete_objects', ['ids' => [11]])], ModelReply::TOOL_USE),
            new ModelReply('I am not allowed to delete products here.', [], ModelReply::END),
        ]);

        $f->assistant()->chat($f->actor(), 'Delete product 11');

        self::assertNotContains('delete_objects', $f->model->toolNames());
        self::assertTrue($f->model->toolResults[0][0]['isError']);
        self::assertArrayHasKey(11, $f->catalog->objects);
        self::assertCount(1, $f->auditRows(AuditLog::BLOCKED));
    }

    public function testReadOnlyPolicyOffersNoWriteTools(): void
    {
        $f = new Fixtures(['policy' => ['operations' => ['read' => true, 'create' => false, 'update' => false, 'delete' => false]]]);
        $f->model = new ScriptedModel([new ModelReply('Hi.', [], ModelReply::END)]);
        $f->assistant()->chat($f->actor(), 'Hello');

        $names = $f->model->toolNames();
        self::assertContains('search_objects', $names);
        self::assertNotContains('create_object', $names);
        self::assertNotContains('update_objects', $names);
    }

    public function testRoleRuleRemovesTools(): void
    {
        $f = new Fixtures(['policy' => ['roleRules' => ['5' => ['operations' => ['update' => false]]]]]);
        $f->model = new ScriptedModel([new ModelReply('Hi.', [], ModelReply::END)]);
        $f->assistant()->chat($f->actor(7, [5]), 'Hello');
        self::assertNotContains('update_objects', $f->model->toolNames());
    }

    public function testValidationErrorGoesBackToTheModel(): void
    {
        $f = new Fixtures();
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'search_objects', ['class' => 'Product', 'filters' => [['field' => 'nope', 'value' => 1]]])], ModelReply::TOOL_USE),
            new ModelReply('That field does not exist.', [], ModelReply::END),
        ]);
        $f->assistant()->chat($f->actor(), 'Search by nope');
        self::assertTrue($f->model->toolResults[0][0]['isError']);
        self::assertStringContainsString('no field', $f->model->toolResults[0][0]['content']);
    }

    public function testStopsAfterMaxSteps(): void
    {
        $f = new Fixtures(['maxSteps' => 2]);
        $call = new ModelReply('', [new ToolCall('t', 'describe_data_model', [])], ModelReply::TOOL_USE);
        $f->model = new ScriptedModel([$call, $call, $call, $call]);
        $reply = $f->assistant()->chat($f->actor(), 'Loop');
        self::assertStringContainsString('stopped after 2 steps', $reply->text);
    }

    public function testSwitchedOffAndDailyLimit(): void
    {
        $f = new Fixtures(['enabled' => false]);
        try {
            $f->assistant()->chat($f->actor(), 'Hi');
            self::fail('expected the switch to stop it');
        } catch (AssistantException) {
        }

        $f = new Fixtures(['dailyLimit' => 1]);
        $f->model = new ScriptedModel([new ModelReply('One.', [], ModelReply::END)]);
        $f->assistant()->chat($f->actor(), 'First');
        $this->expectException(AssistantException::class);
        $f->assistant()->chat($f->actor(), 'Second');
    }

    public function testRefusalIsReportedPlainly(): void
    {
        $f = new Fixtures();
        $f->model = new ScriptedModel([new ModelReply('', [], ModelReply::REFUSAL)]);
        self::assertSame('I can\'t help with that request.', $f->assistant()->chat($f->actor(), 'x')->text);
    }

    public function testHistoryIsCleanedUp(): void
    {
        $h = Assistant::history([
            ['role' => 'assistant', 'text' => 'orphan'],
            ['role' => 'user', 'text' => 'a'],
            ['role' => 'user', 'text' => 'b'],
            ['role' => 'assistant', 'text' => 'c'],
            ['role' => 'system', 'text' => 'ignored role becomes user'],
        ]);
        self::assertSame([['role' => 'user', 'text' => "a\n\nb"], ['role' => 'assistant', 'text' => 'c']], $h);
    }
}
