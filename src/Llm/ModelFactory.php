<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Llm;

use Anthropic\Client;
use Catlyn\AiAssistantBundle\Config\Settings;
use Catlyn\AiAssistantBundle\Exception\ConfigurationException;
use Catlyn\AiAssistantBundle\Security\SecretBox;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ModelFactory
{
    /** Models that take Anthropic's server-side refusal fallback. */
    private const FALLBACK_MODELS = ['claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5'];

    public function __construct(
        private readonly SecretBox $secrets,
        private readonly HttpClientInterface $http,
    ) {
    }

    public function create(Settings $settings): ChatModelInterface
    {
        if (!$settings->isConfigured()) {
            throw new ConfigurationException('The assistant is not set up yet. An admin can add the API key under Setup.');
        }
        $key = $settings->apiKey !== '' ? $this->secrets->open($settings->apiKey) : '';

        if ($settings->provider === 'openai') {
            return new OpenAiCompatibleModel($this->http, $key, $settings->model, $settings->baseUrl ?: 'https://api.openai.com/v1');
        }

        $client = new Client(
            apiKey: $key,
            baseUrl: $settings->baseUrl !== '' ? $settings->baseUrl : null,
            requestOptions: [
                'transporter' => new \GuzzleHttp\Client(['timeout' => 120]),
                'maxRetries' => 2,
            ],
        );
        // A proxy or gateway in baseUrl may not know the beta, so fallbacks only go straight to Anthropic.
        $fallbacks = $settings->fallbacks && $settings->baseUrl === '' && \in_array($settings->model, self::FALLBACK_MODELS, true);

        return new AnthropicModel($client, $settings->model, $settings->effort, $fallbacks);
    }
}
