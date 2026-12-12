<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Support;

use Catlyn\AiAssistantBundle\Llm\ChatModelInterface;
use Catlyn\AiAssistantBundle\Llm\ChatSession;
use Catlyn\AiAssistantBundle\Llm\ModelReply;

/** Plays back a fixed list of replies and records what the assistant sent. */
final class ScriptedModel implements ChatModelInterface, ChatSession
{
    public string $system = '';
    /** @var list<array<string, mixed>> */
    public array $tools = [];
    /** @var list<list<array<string, mixed>>> */
    public array $toolResults = [];

    /** @param list<ModelReply> $replies */
    public function __construct(private array $replies)
    {
    }

    public function open(string $system, array $tools, array $history, string $userMessage): ChatSession
    {
        $this->system = $system;
        $this->tools = $tools;

        return $this;
    }

    public function label(): string
    {
        return 'Scripted';
    }

    public function send(): ModelReply
    {
        return array_shift($this->replies) ?? new ModelReply('Done.', [], ModelReply::END);
    }

    public function addToolResults(array $results): void
    {
        $this->toolResults[] = $results;
    }

    /** @return list<string> */
    public function toolNames(): array
    {
        return array_column($this->tools, 'name');
    }
}
