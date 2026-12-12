<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Config\Policy;

final class ToolRegistry
{
    /** @var array<string, ToolInterface> */
    private array $tools = [];

    /** @param iterable<ToolInterface> $tools */
    public function __construct(iterable $tools)
    {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function get(string $name): ?ToolInterface
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * The tools the model is shown. Anything the policy switches off is not offered at all.
     *
     * @return list<ToolInterface>
     */
    public function available(Policy $policy): array
    {
        return array_values(array_filter($this->tools, static fn (ToolInterface $t) => $t->permits($policy)));
    }

    /** @return list<ToolInterface> */
    public function all(): array
    {
        return array_values($this->tools);
    }
}
