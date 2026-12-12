<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Exception;

final class ValidationException extends AssistantException
{
    /** @param array<string, string> $errors field => message */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
