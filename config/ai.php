<?php

use App\Enums\AiCapability;
use App\Enums\AiProviderType;
use App\Enums\AiTask;

return [
    /*
    |--------------------------------------------------------------------------
    | Policy version
    |--------------------------------------------------------------------------
    |
    | Every AI request records the policy version that authorised it. Bump this
    | value whenever the payload allow-lists below change.
    |
    */
    'policy_version' => 'v3.0',

    'default_timeout' => 30,
    'default_max_retries' => 1,
    'max_payload_bytes' => 16384,
    'max_categories' => 40,

    /*
    |--------------------------------------------------------------------------
    | Provider catalog
    |--------------------------------------------------------------------------
    |
    | Provider definitions are seeded into `ai_providers` on first use so that
    | connections can reference a stable row. Credentials never live here.
    |
    */
    'catalog' => [
        AiProviderType::Ollama->value => [
            'name' => AiProviderType::Ollama->label(),
            'family' => AiProviderType::Ollama->family(),
            'base_url' => AiProviderType::Ollama->defaultBaseUrl(),
            'requires_api_key' => false,
            'is_local' => true,
            'supports_model_discovery' => true,
            'capabilities' => AiProviderType::Ollama->capabilities(),
        ],
        AiProviderType::LmStudio->value => [
            'name' => AiProviderType::LmStudio->label(),
            'family' => AiProviderType::LmStudio->family(),
            'base_url' => AiProviderType::LmStudio->defaultBaseUrl(),
            'requires_api_key' => false,
            'is_local' => true,
            'supports_model_discovery' => true,
            'capabilities' => AiProviderType::LmStudio->capabilities(),
        ],
        AiProviderType::OpenAiCompatible->value => [
            'name' => AiProviderType::OpenAiCompatible->label(),
            'family' => AiProviderType::OpenAiCompatible->family(),
            'base_url' => null,
            'requires_api_key' => false,
            'is_local' => false,
            'supports_model_discovery' => true,
            'capabilities' => AiProviderType::OpenAiCompatible->capabilities(),
        ],
        AiProviderType::OpenAi->value => [
            'name' => AiProviderType::OpenAi->label(),
            'family' => AiProviderType::OpenAi->family(),
            'base_url' => AiProviderType::OpenAi->defaultBaseUrl(),
            'requires_api_key' => true,
            'is_local' => false,
            'supports_model_discovery' => true,
            'capabilities' => AiProviderType::OpenAi->capabilities(),
        ],
        AiProviderType::Anthropic->value => [
            'name' => AiProviderType::Anthropic->label(),
            'family' => AiProviderType::Anthropic->family(),
            'base_url' => AiProviderType::Anthropic->defaultBaseUrl(),
            'requires_api_key' => true,
            'is_local' => false,
            'supports_model_discovery' => false,
            'capabilities' => AiProviderType::Anthropic->capabilities(),
        ],
        AiProviderType::Mistral->value => [
            'name' => AiProviderType::Mistral->label(),
            'family' => AiProviderType::Mistral->family(),
            'base_url' => AiProviderType::Mistral->defaultBaseUrl(),
            'requires_api_key' => true,
            'is_local' => false,
            'supports_model_discovery' => true,
            'capabilities' => AiProviderType::Mistral->capabilities(),
        ],
        AiProviderType::Gemini->value => [
            'name' => AiProviderType::Gemini->label(),
            'family' => AiProviderType::Gemini->family(),
            'base_url' => AiProviderType::Gemini->defaultBaseUrl(),
            'requires_api_key' => true,
            'is_local' => false,
            'supports_model_discovery' => false,
            'capabilities' => AiProviderType::Gemini->capabilities(),
        ],
        AiProviderType::OpenRouter->value => [
            'name' => AiProviderType::OpenRouter->label(),
            'family' => AiProviderType::OpenRouter->family(),
            'base_url' => AiProviderType::OpenRouter->defaultBaseUrl(),
            'requires_api_key' => true,
            'is_local' => false,
            'supports_model_discovery' => true,
            'capabilities' => AiProviderType::OpenRouter->capabilities(),
        ],
        AiProviderType::GenericClassification->value => [
            'name' => AiProviderType::GenericClassification->label(),
            'family' => AiProviderType::GenericClassification->family(),
            'base_url' => null,
            'requires_api_key' => false,
            'is_local' => false,
            'supports_model_discovery' => false,
            'capabilities' => AiProviderType::GenericClassification->capabilities(),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Task taxonomy and privacy allow-lists
    |--------------------------------------------------------------------------
    |
    | `allowed_fields` is the complete set of top-level keys the privacy gateway
    | may emit for a task. Anything else is rejected before dispatch.
    |
    */
    'tasks' => [
        AiTask::BudgetPlanning->value => [
            'label' => AiTask::BudgetPlanning->label(),
            'data_class' => 'planning',
            'capabilities' => [AiCapability::Chat->value, AiCapability::StructuredJson->value],
            'default_allow_hosted' => true,
            'default_allow_transaction_detail' => false,
            'allowed_fields' => ['task', 'period', 'currency', 'expense_categories', 'totals', 'instructions'],
            'instructions' => 'Suggest category budget allocations from the aggregate totals only. Return JSON with summary, limitations and allocations.',
        ],
        AiTask::GoalPlanning->value => [
            'label' => AiTask::GoalPlanning->label(),
            'data_class' => 'planning',
            'capabilities' => [AiCapability::Chat->value, AiCapability::StructuredJson->value],
            'default_allow_hosted' => true,
            'default_allow_transaction_detail' => false,
            'allowed_fields' => ['task', 'period', 'currency', 'expense_categories', 'totals', 'instructions'],
            'instructions' => 'Suggest savings and goal contribution scenarios from the aggregate totals only. Return JSON with summary, limitations and allocations.',
        ],
        AiTask::InvestmentPlanning->value => [
            'label' => AiTask::InvestmentPlanning->label(),
            'data_class' => 'planning',
            'capabilities' => [AiCapability::Chat->value, AiCapability::StructuredJson->value],
            'default_allow_hosted' => true,
            'default_allow_transaction_detail' => false,
            'allowed_fields' => ['task', 'period', 'currency', 'expense_categories', 'totals', 'instructions'],
            'instructions' => 'Explain affordability and model informational scenarios from aggregate totals only. Never recommend trades or money movement. Return JSON with summary, limitations and allocations.',
        ],
        AiTask::TransactionCategorisation->value => [
            'label' => AiTask::TransactionCategorisation->label(),
            'data_class' => 'transaction',
            'capabilities' => [AiCapability::Classification->value, AiCapability::StructuredJson->value],
            'default_allow_hosted' => false,
            'default_allow_transaction_detail' => false,
            'allowed_fields' => ['task', 'direction', 'type', 'amount_bucket', 'currency', 'merchant_pattern', 'category_options', 'instructions'],
            'instructions' => 'Choose one category from category_options. Return JSON with category and confidence.',
        ],
        AiTask::AuditAssistance->value => [
            'label' => AiTask::AuditAssistance->label(),
            'data_class' => 'transaction',
            'capabilities' => [AiCapability::Chat->value, AiCapability::StructuredJson->value],
            'default_allow_hosted' => false,
            'default_allow_transaction_detail' => false,
            'allowed_fields' => ['task', 'direction', 'type', 'amount_bucket', 'currency', 'merchant_pattern', 'category_options', 'instructions'],
            'instructions' => 'Identify possible anomalies using only the permitted fields. Return JSON with findings.',
        ],
        AiTask::RuleGeneration->value => [
            'label' => AiTask::RuleGeneration->label(),
            'data_class' => 'transaction',
            'capabilities' => [AiCapability::Classification->value, AiCapability::StructuredJson->value],
            'default_allow_hosted' => false,
            'default_allow_transaction_detail' => false,
            'allowed_fields' => ['task', 'direction', 'type', 'amount_bucket', 'currency', 'merchant_pattern', 'category_options', 'instructions'],
            'instructions' => 'Propose a deterministic categorisation rule candidate and rationale. Return JSON with condition, action and rationale.',
        ],
        AiTask::ConnectionTest->value => [
            'label' => AiTask::ConnectionTest->label(),
            'data_class' => 'operation',
            'capabilities' => [AiCapability::Chat->value],
            'default_allow_hosted' => true,
            'default_allow_transaction_detail' => false,
            'allowed_fields' => ['task', 'prompt'],
            'instructions' => 'This is a harmless connection test. Do not include financial data.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Privacy guard
    |--------------------------------------------------------------------------
    |
    | Outbound payload keys are scanned recursively. Any key containing one of
    | these fragments is treated as a policy violation.
    |
    */
    'forbidden_key_fragments' => [
        'name', 'email', 'phone', 'address', 'account_number', 'card', 'iban',
        'wallet', 'bank', 'institution', 'merchant_name', 'payee', 'narration',
        'description', 'reference', 'transaction_id', 'member_id', 'user_id',
        'statement', 'receipt', 'attachment', 'secret', 'api_key', 'token',
        'portfolio', 'holding', 'broker', 'notes', 'salary', 'employee',
    ],
];
