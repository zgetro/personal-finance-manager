<?php

use App\Enums\HouseholdRole;
use App\Models\AiRequest;
use App\Models\ApiToken;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Services\HouseholdProvisioner;
use Illuminate\Testing\Fluent\AssertableJson;
use Inertia\Testing\AssertableInertia;

function aiPagesHousehold(User $owner): Household
{
    return app(HouseholdProvisioner::class)->create($owner, [
        'name' => 'Pages household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);
}

function aiPagesMember(Household $household): User
{
    $member = User::factory()->create();

    HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $member->id,
        'role' => HouseholdRole::Member,
        'can_view_all_finances' => false,
        'joined_at' => now(),
    ]);

    return $member;
}

test('guests are redirected away from the AI assistant and settings', function () {
    $this->get(route('ai.index'))->assertRedirect(route('login'));
    $this->get(route('settings.ai.index'))->assertRedirect(route('login'));
});

test('an owner can open every AI page', function () {
    $owner = User::factory()->create();
    aiPagesHousehold($owner);

    $this->actingAs($owner)
        ->get(route('ai.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('ai/index')
            ->has('tasks')
            ->has('privacyFields')
            ->where('configured', false));

    $this->actingAs($owner)
        ->get(route('settings.ai.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/ai/index')
            ->has('connections')
            ->has('providerTypes'));

    $this->actingAs($owner)
        ->get(route('settings.ai.routing.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/ai/routing')
            ->has('tasks'));

    $this->actingAs($owner)
        ->get(route('settings.ai.usage.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/ai/usage')
            ->has('summary'));

    $this->actingAs($owner)
        ->get(route('settings.ai.rules.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/ai/rules')
            ->has('candidates'));
});

test('members cannot open administrator AI settings', function () {
    $owner = User::factory()->create();
    $household = aiPagesHousehold($owner);
    $member = aiPagesMember($household);

    $this->actingAs($member)
        ->get(route('settings.ai.index'))
        ->assertForbidden();

    $this->actingAs($member)
        ->get(route('settings.ai.routing.index'))
        ->assertForbidden();

    $this->actingAs($member)
        ->get(route('settings.ai.usage.index'))
        ->assertForbidden();
});

test('a usage record can only be viewed by the household that owns it', function () {
    $owner = User::factory()->create();
    $household = aiPagesHousehold($owner);

    $other = User::factory()->create();
    $otherHousehold = aiPagesHousehold($other);

    $request = AiRequest::create([
        'household_id' => $otherHousehold->id,
        'task' => 'budget_planning',
        'status' => 'success',
        'policy_version' => 'v3.0',
        'policy_decision' => 'allowed',
        'completed_at' => now(),
    ]);

    $this->actingAs($owner)
        ->get(route('settings.ai.usage.show', $request))
        ->assertNotFound();
});

test('the AI API exposes task privacy metadata to token holders', function () {
    $owner = User::factory()->create();
    aiPagesHousehold($owner);

    $token = ApiToken::create([
        'user_id' => $owner->id,
        'household_id' => $owner->household()?->id,
        'name' => 'CLI',
        'token_hash' => hash('sha256', 'secret-token'),
        'abilities' => ['read'],
    ]);

    expect($token->isActive())->toBeTrue();

    $this->withHeader('Authorization', 'Bearer secret-token')
        ->getJson('/api/v1/ai/tasks')
        ->assertOk()
        ->assertJson(fn (AssertableJson $json) => $json
            ->has('data')
            ->etc());
});

test('the AI API rejects requests without a bearer token', function () {
    $this->getJson('/api/v1/ai/tasks')->assertUnauthorized();
});
