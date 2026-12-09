<?php

namespace App\Enums;

enum AiProviderType: string
{
    case Ollama = 'ollama';
    case LmStudio = 'lm_studio';
    case OpenAiCompatible = 'openai_compatible';
    case OpenAi = 'openai';
    case Anthropic = 'anthropic';
    case Mistral = 'mistral';
    case Gemini = 'gemini';
    case OpenRouter = 'openrouter';
    case GenericClassification = 'generic_classification';

    public function label(): string
    {
        return match ($this) {
            self::Ollama => 'Ollama (local)',
            self::LmStudio => 'LM Studio (local)',
            self::OpenAiCompatible => 'OpenAI-compatible endpoint',
            self::OpenAi => 'OpenAI',
            self::Anthropic => 'Anthropic',
            self::Mistral => 'Mistral',
            self::Gemini => 'Google Gemini',
            self::OpenRouter => 'OpenRouter gateway',
            self::GenericClassification => 'Generic classification API',
        };
    }

    public function family(): string
    {
        return match ($this) {
            self::Ollama, self::LmStudio => 'local',
            self::Anthropic => 'anthropic',
            self::Gemini => 'gemini',
            self::GenericClassification => 'classification',
            default => 'openai-compatible',
        };
    }

    public function isLocal(): bool
    {
        return $this->family() === 'local';
    }

    public function requiresApiKey(): bool
    {
        return ! $this->isLocal();
    }

    public function defaultBaseUrl(): ?string
    {
        return match ($this) {
            self::Ollama => 'http://localhost:11434',
            self::LmStudio => 'http://localhost:1234/v1',
            self::OpenAi => 'https://api.openai.com/v1',
            self::Anthropic => 'https://api.anthropic.com',
            self::Mistral => 'https://api.mistral.ai/v1',
            self::Gemini => 'https://generativelanguage.googleapis.com',
            self::OpenRouter => 'https://openrouter.ai/api/v1',
            default => null,
        };
    }

    public function supportsModelDiscovery(): bool
    {
        return in_array($this, [self::Ollama, self::LmStudio, self::OpenAiCompatible, self::OpenAi, self::Mistral, self::OpenRouter], true);
    }

    /**
     * @return array<int, string>
     */
    public function capabilities(): array
    {
        return match ($this) {
            self::GenericClassification => [AiCapability::Classification->value],
            default => [
                AiCapability::Chat->value,
                AiCapability::StructuredJson->value,
                AiCapability::Classification->value,
            ],
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Ollama => 'Runs models on this machine. No financial data leaves the host.',
            self::LmStudio => 'Local OpenAI-compatible server. Best default for transaction-level tasks.',
            self::OpenAiCompatible => 'Any endpoint that implements the OpenAI chat completions contract.',
            self::OpenAi => 'Hosted OpenAI models. Planning tasks receive aggregates only.',
            self::Anthropic => 'Hosted Anthropic models with the Messages API.',
            self::Mistral => 'Hosted Mistral models through their OpenAI-compatible API.',
            self::Gemini => 'Google Gemini through the Generative Language API.',
            self::OpenRouter => 'Gateway that routes to many models; actual model is attributed.',
            self::GenericClassification => 'A decision or classification endpoint implementing the adapter contract.',
        };
    }

    /**
     * @return array<int, array{value: string, label: string, description: string, family: string, is_local: bool, requires_api_key: bool, base_url: string|null, capabilities: array<int, string>}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => [
            'value' => $type->value,
            'label' => $type->label(),
            'description' => $type->description(),
            'family' => $type->family(),
            'is_local' => $type->isLocal(),
            'requires_api_key' => $type->requiresApiKey(),
            'base_url' => $type->defaultBaseUrl(),
            'capabilities' => $type->capabilities(),
        ], self::cases());
    }
}
