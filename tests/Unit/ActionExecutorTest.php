<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Unit;

use Catlyn\AiAssistantBundle\Exception\AssistantException;
use Catlyn\AiAssistantBundle\Llm\ModelReply;
use Catlyn\AiAssistantBundle\Llm\ToolCall;
use Catlyn\AiAssistantBundle\Tests\Support\Fixtures;
use Catlyn\AiAssistantBundle\Tests\Support\ScriptedModel;
use PHPUnit\Framework\TestCase;

final class ActionExecutorTest extends TestCase
{
    private function prepareUpdate(Fixtures $f): string
    {
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'update_objects', ['ids' => [11, 12], 'values' => ['price' => '99.00']])], ModelReply::TOOL_USE),
            new ModelReply('Ready to confirm.', [], ModelReply::END),
        ]);
        $reply = $f->assistant()->chat($f->actor(), 'Set the price of 11 and 12 to 99')->toArray();

        return $reply['displays'][0]['action']['id'];
    }

    public function testConfirmAppliesOnce(): void
    {
        $f = new Fixtures();
        $id = $this->prepareUpdate($f);
        self::assertSame(89.9, $f->catalog->objects[11]['values']['price']);

        $result = $f->executor()->confirm($id, $f->actor());
        self::assertSame('done', $result['status']);
        self::assertSame(99.0, $f->catalog->objects[11]['values']['price']);
        self::assertSame(99.0, $f->catalog->objects[12]['values']['price']);

        $this->expectException(AssistantException::class);
        $f->executor()->confirm($id, $f->actor());
    }

    public function testOnlyTheOwnerCanConfirm(): void
    {
        $f = new Fixtures();
        $id = $this->prepareUpdate($f);
        $this->expectException(AssistantException::class);
        $f->executor()->confirm($id, $f->actor(8));
    }

    public function testCancelLeavesDataAlone(): void
    {
        $f = new Fixtures();
        $id = $this->prepareUpdate($f);
        $f->executor()->cancel($id, $f->actor());
        self::assertSame(89.9, $f->catalog->objects[11]['values']['price']);
        $this->expectException(AssistantException::class);
        $f->executor()->confirm($id, $f->actor());
    }

    public function testPolicyIsCheckedAgainAtConfirm(): void
    {
        $f = new Fixtures();
        $id = $this->prepareUpdate($f);
        $settings = $f->settings->load();
        $policy = $settings->policy->toArray();
        $policy['operations']['update'] = false;
        $f->settings->save($settings->with(['policy' => $policy]), 1);

        try {
            $f->executor()->confirm($id, $f->actor());
            self::fail('expected the new policy to block it');
        } catch (AssistantException) {
        }
        self::assertSame(89.9, $f->catalog->objects[11]['values']['price']);
    }

    public function testDeleteGoesThroughWhenAllowed(): void
    {
        $f = new Fixtures(['policy' => ['operations' => ['read' => true, 'create' => true, 'update' => true, 'delete' => true]]]);
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'delete_objects', ['ids' => [12]])], ModelReply::TOOL_USE),
            new ModelReply('Confirm to delete.', [], ModelReply::END),
        ]);
        $reply = $f->assistant()->chat($f->actor(), 'Delete 12')->toArray();
        $action = $reply['displays'][0]['action'];
        self::assertTrue($action['preview']['destructive']);
        self::assertSame([], $f->catalog->deleted);

        $result = $f->executor()->confirm($action['id'], $f->actor());
        self::assertSame('done', $result['status']);
        self::assertSame([12], $f->catalog->deleted);
    }

    public function testCreateInForbiddenFolderFailsBeforeTheCard(): void
    {
        $f = new Fixtures();
        $f->model = new ScriptedModel([
            new ModelReply('', [new ToolCall('t1', 'create_object', ['class' => 'Product', 'folder' => '/Secret', 'values' => ['name' => 'X']])], ModelReply::TOOL_USE),
            new ModelReply('You may not create there.', [], ModelReply::END),
        ]);
        $reply = $f->assistant()->chat($f->actor(), 'Create X in /Secret')->toArray();
        self::assertSame([], $reply['displays']);
        self::assertTrue($f->model->toolResults[0][0]['isError']);
    }
}
