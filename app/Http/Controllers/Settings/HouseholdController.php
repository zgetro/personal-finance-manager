<?php

namespace App\Http\Controllers\Settings;

use App\Enums\HouseholdRole;
use App\Http\Controllers\Controller;
use App\Models\HouseholdInvitation;
use App\Models\HouseholdMember;
use App\Notifications\HouseholdInvitationNotification;
use App\Services\CurrencyExchange;
use App\Support\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class HouseholdController extends Controller
{
    public function edit(Request $request, CurrencyExchange $exchange): Response
    {
        $household = $this->household($request);
        $membership = $this->membership($request);

        $members = $household->members()
            ->with('user')
            ->get()
            ->map(fn (HouseholdMember $member) => [
                'id' => $member->id,
                'user_id' => $member->user_id,
                'name' => $member->user->name,
                'email' => $member->user->email,
                'role' => $member->role->value,
                'role_label' => $member->role->label(),
                'currency_code' => $member->resolvedCurrency(),
                'can_view_all_finances' => $member->can_view_all_finances,
                'joined_at' => $member->joined_at?->format('d M Y'),
            ]);

        $invitations = $household->invitations()
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (HouseholdInvitation $invitation) => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role,
                'currency_code' => $invitation->currency_code ?? $household->currency_code,
                'token' => $invitation->token,
                'expires_at' => $invitation->expires_at?->format('d M Y'),
                'is_pending' => $invitation->isPending(),
            ]);

        return Inertia::render('settings/household', [
            'household' => [
                'id' => $household->id,
                'name' => $household->name,
                'country_code' => $household->country_code,
                'currency_code' => $household->currency_code,
                'timezone' => $household->timezone,
                'financial_year_start_month' => $household->financial_year_start_month,
            ],
            'members' => $members,
            'invitations' => $invitations,
            'canManage' => $membership->isAdmin(),
            'countries' => Countries::options(),
            'currencies' => $exchange->availableCurrencies($household->currency_code),
            'currencyOptions' => $exchange->currencyOptions($household->currency_code),
            'roles' => HouseholdRole::options(),
            'timezones' => ['Asia/Kolkata', 'America/New_York', 'Europe/London', 'Asia/Dubai', 'Asia/Singapore', 'Australia/Sydney', 'America/Toronto', 'Europe/Berlin'],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $household = $this->household($request);

        abort_unless($this->membership($request)->isAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'country_code' => ['required', 'string', 'size:2'],
            'currency_code' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'string', 'max:64'],
            'financial_year_start_month' => ['required', 'integer', 'between:1,12'],
        ]);

        $old = $household->only(['name', 'country_code', 'currency_code', 'timezone', 'financial_year_start_month']);
        $household->update($validated);

        $this->audit($request, 'household.updated', $household, $old, $validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Household settings updated.']);

        return back();
    }

    public function storeInvitation(Request $request, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);

        abort_unless($this->membership($request)->isAdmin(), 403);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(['admin', 'member', 'viewer'])],
            'currency_code' => ['nullable', 'string', 'size:3', Rule::in($exchange->availableCurrencies($household->currency_code))],
        ]);

        $existingMember = $household->users()->where('email', $validated['email'])->exists();
        abort_if($existingMember, 422, 'That person is already a household member.');

        $invitation = $household->invitations()->create([
            'invited_by' => $request->user()->id,
            'email' => $validated['email'],
            'role' => $validated['role'],
            'currency_code' => strtoupper($validated['currency_code'] ?? $household->currency_code),
            'token' => Str::random(48),
            'expires_at' => now()->addDays(7),
        ]);

        try {
            Notification::route('mail', $invitation->email)
                ->notify(new HouseholdInvitationNotification($invitation));
        } catch (Throwable $exception) {
            report($exception);
        }

        $this->audit($request, 'household.invitation_sent', $invitation, [], [
            'email' => $invitation->email,
            'role' => $invitation->role,
            'currency_code' => $invitation->currency_code,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Invitation created and emailed. You can also share the invite link below (expires in 7 days).',
        ]);

        return back();
    }

    public function destroyInvitation(Request $request, HouseholdInvitation $invitation): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($invitation->household_id === $household->id, 404);
        abort_unless($this->membership($request)->isAdmin(), 403);

        $invitation->update(['revoked_at' => now()]);
        $this->audit($request, 'household.invitation_revoked', $invitation, ['email' => $invitation->email]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invitation revoked.']);

        return back();
    }

    public function updateMember(Request $request, HouseholdMember $member, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($member->household_id === $household->id, 404);
        abort_unless($this->membership($request)->isAdmin(), 403);
        abort_if($member->role === HouseholdRole::Owner, 422, 'The household owner role cannot be changed.');

        $validated = $request->validate([
            'role' => ['required', Rule::in(['admin', 'member', 'viewer'])],
            'currency_code' => ['nullable', 'string', 'size:3', Rule::in($exchange->availableCurrencies($household->currency_code))],
            'can_view_all_finances' => ['required', 'boolean'],
        ]);

        $old = [
            'role' => $member->role->value,
            'currency_code' => $member->resolvedCurrency(),
            'can_view_all_finances' => $member->can_view_all_finances,
        ];

        $member->update([
            'role' => $validated['role'],
            'currency_code' => isset($validated['currency_code'])
                ? strtoupper($validated['currency_code'])
                : $member->currency_code,
            'can_view_all_finances' => $validated['can_view_all_finances'],
        ]);

        $this->audit($request, 'household.member_permissions_updated', $member, $old, [
            'role' => $member->role->value,
            'currency_code' => $member->resolvedCurrency(),
            'can_view_all_finances' => $member->can_view_all_finances,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Member permissions updated.']);

        return back();
    }

    public function destroyMember(Request $request, HouseholdMember $member): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($member->household_id === $household->id, 404);
        abort_unless($this->membership($request)->isAdmin(), 403);
        abort_if($member->role === HouseholdRole::Owner, 422, 'The household owner cannot be removed.');
        abort_if($member->user_id === $request->user()->id, 422, 'You cannot remove yourself.');

        $this->audit($request, 'household.member_removed', $member, ['user_id' => $member->user_id]);
        $member->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Member removed from the household.']);

        return back();
    }
}
