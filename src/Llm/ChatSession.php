<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Llm;

interface ChatSession
{
    /** Sends the conversation so far and records the model's turn in it. */
    public function send(): ModelReply;

    /** @param list<array{id: string, content: string, isError: bool}> $results one per tool call of the last reply */
    public function addToolResults(array $results): void;
}
