<?php

use App\Enums\AiTask;
use App\Enums\HouseholdRole;
use App\Models\AiConnection;
use App\Models\AiRequest;
use App\Models\AiTaskRoute;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Services\Ai\AiConnectionManager;
use App\Services\Ai\AiProviderRegistry;
use App\Services\Ai\AiTaskRouter;
use App\Services\HouseholdProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function aiIntegrationHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Integration household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function aiIntegrationConnection(Household $household, User $user, array $overrides = []): AiConnection
{
    $provider = app(AiProviderRegistry::class)->find($overrides['provider_key'] ?? 'openai');

    return AiConnection::create([
        'household_id' => $household->id,
        'ai_provider_id' => $provider->id,
        'name' => $overrides['name'] ?? 'Test provider',
        'base_url' => $overrides['base_url'] ?? 'https://api.openai.com/v1',
        'api_key' => array_key_exists('api_key', $overrides) ? $overrides['api_key'] : 'sk-test-secret',
        'default_model' => $overrides['default_model'] ?? 'gpt-test',
        'is_local' => $provider->is_local,
        'capabilities' => $provider->capabilities,
        'status' => $overrides['status'] ?? 'not_tested',
        'is_enabled' => $overrides['is_enabled'] ?? true,
        'created_by' => $user->id,
    ]);
}

test('an administrator can store an encrypted provider connection', function () {
    $owner = User::factory()->create();
    $household = aiIntegrationHousehold($owner);

    $this->actingAs($owner)
        ->post(route('settings.ai.providers.store'), [
            'provider_key' => 'openai_compatible',
            'name' => 'Self-hosted gateway',
            'base_url' => 'http://gateway.local:8080/v1',
            'api_key' => 'sk-secret-1234',
            'default_model' => 'family-model',
            'timeout_seconds' => 20,
            'max_retries' => 1,
        ])
        ->assertRedirect();

    $connection = AiConnection::query()->firstOrFail();

    expect($connection->household_id)->toBe($household->id)
        ->and($connection->api_key)->toBe('sk-secret-1234')
        ->and($connection->maskedApiKey())->toContain('1234')
        ->and($connection->maskedApiKey())->not->toBe('sk-secret-1234')
        ->and($connection->is_enabled)->toBeFalse()
        ->and($connection->status->value)->toBe('not_tested');

    expect(DB::table('ai_connections')->value('api_key'))->not->toBe('sk-secret-1234');
});

test('household members cannot manage provider connections', function () {
    $owner = User::factory()->create();
    $household = aiIntegrationHousehold($owner);
    $member = User::factory()->create();

    HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $member->id,
        'role' => HouseholdRole::Member,
        'can_view_all_finances' => false,
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->post(route('settings.ai.providers.store'), [
            'provider_key' => 'openai',
            'name' => 'Blocked',
            'default_model' => 'gpt-test',
        ])
        ->assertForbidden();
});

test('testing a connection records the actual model, latency and token usage', function () {
    $owner = User::factory()->create();
    $household = aiIntegrationHousehold($owner);
    $connection = aiIntegrationConnection($household, $owner);

    Http::fake([
        'api.openai.com/v1/chat/completions' => Http::response([
            'model' => 'gpt-test-2026',
            'choices' => [
                ['message' => ['content' => 'ready'], 'finish_reason' => 'stop'],
            ],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 1],
        ]),
    ]);

    $this->actingAs($owner)
        ->post(route('settings.ai.providers.test', $connection))
        ->assertRedirect();

    $connection->refresh();

    expect($connection->status->value)->toBe('connected')
        ->and($connection->last_tested_at)->not->toBeNull();

    $test = $connection->tests()->latest('tested_at')->firstOrFail();
    expect($test->model_used)->toBe('gpt-test-2026')
        ->and($test->latency_ms)->toBeInt()
        ->and($test->safe_message)->toContain('gpt-test-2026');

    $request = AiRequest::query()->where('task', AiTask::ConnectionTest->value)->firstOrFail();
    expect($request->status->value)->toBe('success')
        ->and($request->actual_model)->toBe('gpt-test-2026')
        ->and($request->usage->total_tokens)->toBe(13);
});

test('a failed connection test exposes a safe error category', function () {
    $owner = User::factory()->create();
    $household = aiIntegrationHousehold($owner);
    $connection = aiIntegrationConnection($household, $owner);

    Http::fake([
        'api.openai.com/v1/chat/completions' => Http::response(['error' => ['message' => 'invalid key']], 401),
    ]);

    $this->actingAs($owner)
        ->post(route('settings.ai.providers.test', $connection))
        ->assertRedirect();

    $test = $connection->refresh()->tests()->latest('tested_at')->firstOrFail();

    expect($connection->status->value)->toBe('failed')
        ->and($test->error_category)->toBe('authentication')
        ->and($test->safe_message)->toContain('Authentication was rejected')
        ->and($test->safe_message)->not->toContain('invalid key');
});

test('a hosted provider cannot be enabled without a credential', function () {
    $owner = User::factory()->create();
    $household = aiIntegrationHousehold($owner);
    $connection = aiIntegrationConnection($household, $owner, [
        'api_key' => null,
        'status' => 'not_configured',
        'is_enabled' => false,
    ]);

    $this->actingAs($owner)
        ->post(route('settings.ai.providers.enable', $connection))
        ->assertSessionHasErrors('connection');

    expect($connection->refresh()->is_enabled)->toBeFalse();
});

test('unlinking removes the credential and preserves historical usage', function () {
    $owner = User::factory()->create();
    $household = aiIntegrationHousehold($owner);
    $connection = aiIntegrationConnection($household, $owner);

    AiRequest::create([
        'household_id' => $household->id,
        'user_id' => $owner->id,
        'task' => AiTask::BudgetPlanning,
        'ai_connection_id' => $connection->id,
        'status' => 'success',
        'policy_version' => 'v3.0',
        'policy_decision' => 'allowed',
        'completed_at' => now(),
    ]);

    $this->actingAs($owner)
        ->delete(route('settings.ai.providers.destroy', $connection))
        ->assertRedirect();

    $connection->refresh();

    expect($connection->is_enabled)->toBeFalse()
        ->and($connection->status->value)->toBe('unlinked')
        ->and($connection->unlinked_at)->not->toBeNull()
        ->and($connection->api_key)->toBeNull()
        ->and(AiRequest::query()->where('household_id', $household->id)->exists())->toBeTrue();
});

test('a disabled provider is not eligible for task routing', function () {
    $owner = User::factory()->create();
    $household = aiIntegrationHousehold($owner);
    $connection = aiIntegrationConnection($household, $owner);

    AiTaskRoute::create([
        'household_id' => $household->id,
        'task' => AiTask::BudgetPlanning,
        'ai_connection_id' => $connection->id,
        'is_enabled' => true,
        'priority' => 0,
    ]);

    $router = app(AiTaskRouter::class);

    expect($router->routesFor(AiTask::BudgetPlanning, $household))->toHaveCount(1);

    app(AiConnectionManager::class)->disable($connection, $owner);

    expect($router->routesFor(AiTask::BudgetPlanning, $household))->toHaveCount(0);
});
