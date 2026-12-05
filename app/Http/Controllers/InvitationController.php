<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Enums\HouseholdRole;
use App\Models\AuditLog;
use App\Models\HouseholdInvitation;
use App\Models\HouseholdMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $invitation = $this->pendingInvitation($token);

        if ($request->user() !== null) {
            return $this->acceptFor($request, $invitation, $request->user());
        }

        if ($this->emailAlreadyRegistered($invitation)) {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'An account already exists for this email. Log in to accept the invitation.',
            ]);

            return redirect()->guest(route('login'));
        }

        return Inertia::render('auth/accept-invitation', [
            'token' => $invitation->token,
            'email' => $invitation->email,
            'householdName' => $invitation->household->name,
            'roleLabel' => HouseholdRole::from($invitation->role)->label(),
            'currencyCode' => $invitation->currency_code ?? $invitation->household->currency_code,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->pendingInvitation($token);

        if ($request->user() !== null) {
            return $this->acceptFor($request, $invitation, $request->user());
        }

        abort_if(
            $this->emailAlreadyRegistered($invitation),
            409,
            'An account already exists for this email. Please log in to accept the invitation.',
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ]);

        $user = DB::transaction(function () use ($invitation, $validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $invitation->email,
                'password' => $validated['password'],
            ]);

            $user->markEmailAsVerified();

            $this->joinHousehold($invitation, $user);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('auth.password_confirmed_at', now()->unix());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'You joined '.$invitation->household->name.'.',
        ]);

        return to_route('passkeys.setup');
    }

    private function acceptFor(
        Request $request,
        HouseholdInvitation $invitation,
        User $user,
    ): RedirectResponse {
        abort_unless(
            strcasecmp($invitation->email, $user->email) === 0,
            403,
            'This invitation was issued to a different email address.',
        );

        $alreadyMember = $invitation->household->members()
            ->where('user_id', $user->id)
            ->exists();

        abort_if($alreadyMember, 409, 'You are already a member of this household.');

        DB::transaction(fn () => $this->joinHousehold($invitation, $user));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'You joined '.$invitation->household->name.'.',
        ]);

        return to_route('dashboard');
    }

    private function joinHousehold(HouseholdInvitation $invitation, User $user): void
    {
        HouseholdMember::create([
            'household_id' => $invitation->household_id,
            'user_id' => $user->id,
            'role' => $invitation->role,
            'currency_code' => $invitation->currency_code ?? $invitation->household->currency_code,
            'can_view_all_finances' => false,
            'joined_at' => now(),
        ]);

        $invitation->update(['accepted_at' => now()]);

        AuditLog::record(
            $invitation->household,
            $user,
            'household.invitation_accepted',
            $invitation,
            [],
            [
                'role' => $invitation->role,
                'currency_code' => $invitation->currency_code ?? $invitation->household->currency_code,
                'user_id' => $user->id,
            ],
        );
    }

    private function pendingInvitation(string $token): HouseholdInvitation
    {
        $invitation = HouseholdInvitation::query()
            ->where('token', $token)
            ->firstOrFail();

        abort_unless($invitation->isPending(), 410, 'This invitation is no longer valid.');

        return $invitation;
    }

    private function emailAlreadyRegistered(HouseholdInvitation $invitation): bool
    {
        return User::query()
            ->where('email', $invitation->email)
            ->exists();
    }
}
