<?php

use App\Enums\HouseholdRole;
use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Notifications\HouseholdInvitationNotification;
use App\Plugins\PluginManager;
use App\Services\CurrencyExchange;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function createInvitationHousehold(User $owner): Household
{
    $household = Household::create([
        'name' => 'Invitation household',
        'country_code' => 'IN',
        'currency_code' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'financial_year_start_month' => 4,
    ]);

    HouseholdMember::create([
        'household_id' => $household->id,
        'user_id' => $owner->id,
        'role' => HouseholdRole::Owner,
        'can_view_all_finances' => true,
        'joined_at' => now(),
    ]);

    return $household;
}

function createPendingInvitation(Household $household, User $owner, string $email = 'invitee@example.com'): HouseholdInvitation
{
    return $household->invitations()->create([
        'invited_by' => $owner->id,
        'email' => $email,
        'role' => HouseholdRole::Member->value,
        'token' => 'invitation-token',
        'expires_at' => now()->addDays(7),
    ]);
}

test('an invited guest sees the set password page', function () {
    $owner = User::factory()->create();
    $household = createInvitationHousehold($owner);
    $invitation = createPendingInvitation($household, $owner);

    $this->get(route('invitations.accept', $invitation->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/accept-invitation')
            ->where('email', $invitation->email)
            ->where('householdName', $household->name)
            ->where('roleLabel', 'Member'),
        );
});

test('an invited guest can set a password and join the household', function () {
    $owner = User::factory()->create();
    $household = createInvitationHousehold($owner);
    $invitation = createPendingInvitation($household, $owner);

    $response = $this->post(route('invitations.store', $invitation->token), [
        'name' => 'Invited User',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertRedirect(route('passkeys.setup', absolute: false));

    $this->assertAuthenticated();

    $user = User::query()->where('email', $invitation->email)->firstOrFail();

    expect($user->name)->toBe('Invited User')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('password', $user->password))->toBeTrue()
        ->and(HouseholdMember::query()
            ->where('household_id', $household->id)
            ->where('user_id', $user->id)
            ->exists())->toBeTrue()
        ->and($invitation->refresh()->accepted_at)->not->toBeNull();
});

test('an existing account is sent to login instead of changing its password', function () {
    $owner = User::factory()->create();
    $household = createInvitationHousehold($owner);
    $invitation = createPendingInvitation($household, $owner);

    $existing = User::factory()->create(['email' => $invitation->email]);

    $this->get(route('invitations.accept', $invitation->token))
        ->assertRedirect(route('login'));

    $this->post(route('invitations.store', $invitation->token), [
        'name' => 'Hijacker',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertStatus(409);

    expect(Hash::check('password', $existing->refresh()->password))->toBeTrue();
});

test('an authenticated user with a matching email can accept the invitation', function () {
    $owner = User::factory()->create();
    $household = createInvitationHousehold($owner);
    $invitation = createPendingInvitation($household, $owner);

    $user = User::factory()->create(['email' => $invitation->email]);

    $this->actingAs($user)
        ->get(route('invitations.accept', $invitation->token))
        ->assertRedirect(route('dashboard'));

    expect(HouseholdMember::query()
        ->where('household_id', $household->id)
        ->where('user_id', $user->id)
        ->exists())->toBeTrue()
        ->and($invitation->refresh()->accepted_at)->not->toBeNull();
});

test('an authenticated user with a different email cannot accept the invitation', function () {
    $owner = User::factory()->create();
    $household = createInvitationHousehold($owner);
    $invitation = createPendingInvitation($household, $owner);

    $other = User::factory()->create();

    $this->actingAs($other)
        ->get(route('invitations.accept', $invitation->token))
        ->assertForbidden();
});

test('an expired invitation cannot be accepted', function () {
    $owner = User::factory()->create();
    $household = createInvitationHousehold($owner);
    $invitation = createPendingInvitation($household, $owner);
    $invitation->update(['expires_at' => now()->subDay()]);

    $this->get(route('invitations.accept', $invitation->token))
        ->assertStatus(410);
});

test('creating an invitation emails the invited address', function () {
    Notification::fake();

    $owner = User::factory()->create();
    createInvitationHousehold($owner);

    $this->actingAs($owner)
        ->post(route('settings.household.invitations.store'), [
            'email' => 'invitee@example.com',
            'role' => 'member',
        ])
        ->assertRedirect();

    $invitation = HouseholdInvitation::query()->firstOrFail();

    Notification::assertSentOnDemand(
        HouseholdInvitationNotification::class,
        fn (HouseholdInvitationNotification $notification, array $channels, object $notifiable) => $notification->invitation->is($invitation)
            && $notifiable->routes['mail'] === 'invitee@example.com',
    );
});

test('an invitation stores the invited member earning currency', function () {
    Notification::fake();

    app(PluginManager::class)->setEnabled(CurrencyExchange::PLUGIN_KEY, true);

    $owner = User::factory()->create();
    $household = createInvitationHousehold($owner);

    $this->actingAs($owner)
        ->post(route('settings.household.invitations.store'), [
            'email' => 'abroad@example.com',
            'role' => 'member',
            'currency_code' => 'USD',
        ])
        ->assertRedirect();

    $invitation = HouseholdInvitation::query()->firstOrFail();

    expect($invitation->currency_code)->toBe('USD');

    auth()->logout();

    $this->post(route('invitations.store', $invitation->token), [
        'name' => 'Abroad Member',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect();

    $member = HouseholdMember::query()->where('household_id', $household->id)->latest('id')->firstOrFail();

    expect($member->currency_code)->toBe('USD');
});
