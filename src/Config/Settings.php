<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Config;

use Catlyn\AiAssistantBundle\Exception\ValidationException;
use Catlyn\AiAssistantBundle\Llm\AnthropicModel;

final class Settings
{
    public const PROVIDERS = ['anthropic', 'openai'];
    public const EFFORTS = ['low', 'medium', 'high'];

    public function __construct(
        public readonly bool $enabled,
        public readonly string $assistantName,
        public readonly string $provider,
        public readonly string $model,
        public readonly string $apiKey,
        public readonly string $baseUrl,
        public readonly string $effort,
        public readonly bool $fallbacks,
        public readonly int $maxSteps,
        public readonly int $dailyLimit,
        public readonly Policy $policy,
    ) {
    }

    public static function defaults(): self
    {
        return new self(false, 'Catlyn Assistant', 'anthropic', AnthropicModel::DEFAULT_MODEL, '', '', 'medium', true, 8, 200, Policy::defaults());
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $d = self::defaults();
        $provider = \in_array($data['provider'] ?? null, self::PROVIDERS, true) ? $data['provider'] : $d->provider;

        return new self(
            (bool) ($data['enabled'] ?? $d->enabled),
            trim((string) ($data['assistantName'] ?? $d->assistantName)) ?: $d->assistantName,
            $provider,
            trim((string) ($data['model'] ?? '')) ?: ($provider === 'anthropic' ? $d->model : ''),
            (string) ($data['apiKey'] ?? ''),
            trim((string) ($data['baseUrl'] ?? '')),
            \in_array($data['effort'] ?? null, self::EFFORTS, true) ? $data['effort'] : $d->effort,
            (bool) ($data['fallbacks'] ?? $d->fallbacks),
            max(1, min(20, (int) ($data['maxSteps'] ?? $d->maxSteps))),
            max(0, (int) ($data['dailyLimit'] ?? $d->dailyLimit)),
            Policy::fromArray(\is_array($data['policy'] ?? null) ? $data['policy'] : []),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'assistantName' => $this->assistantName,
            'provider' => $this->provider,
            'model' => $this->model,
            'apiKey' => $this->apiKey,
            'baseUrl' => $this->baseUrl,
            'effort' => $this->effort,
            'fallbacks' => $this->fallbacks,
            'maxSteps' => $this->maxSteps,
            'dailyLimit' => $this->dailyLimit,
            'policy' => $this->policy->toArray(),
        ];
    }

    public function with(array $changes): self
    {
        return self::fromArray(array_replace($this->toArray(), $changes));
    }

    public function isConfigured(): bool
    {
        return $this->model !== '' && ($this->apiKey !== '' || $this->provider === 'openai' && $this->baseUrl !== '');
    }

    public function validate(): void
    {
        $errors = [];
        if ($this->model === '') {
            $errors['model'] = 'Enter the model name.';
        }
        if ($this->provider === 'anthropic' && $this->apiKey === '') {
            $errors['apiKey'] = 'Enter the Claude API key.';
        }
        if ($this->provider === 'openai' && $this->apiKey === '' && $this->baseUrl === '') {
            $errors['apiKey'] = 'Enter an API key, or the base URL of a provider that needs none.';
        }
        if ($this->baseUrl !== '' && !preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', $this->baseUrl)) {
            $errors['baseUrl'] = 'Enter a full URL starting with https://.';
        }
        if ($errors !== []) {
            throw new ValidationException('Some settings need fixing.', $errors);
        }
        $this->policy->validate();
    }
}
