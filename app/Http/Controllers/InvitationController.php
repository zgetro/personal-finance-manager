<?php

namespace App\Http\Controllers;

use App\Models\HouseholdInvitation;
use App\Models\HouseholdMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InvitationController extends Controller
{
    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = HouseholdInvitation::query()
            ->where('token', $token)
            ->firstOrFail();

        abort_unless($invitation->isPending(), 410, 'This invitation is no longer valid.');
        abort_unless(
            strcasecmp($invitation->email, $request->user()->email) === 0,
            403,
            'This invitation was issued to a different email address.',
        );

        $alreadyMember = $invitation->household->members()
            ->where('user_id', $request->user()->id)
            ->exists();

        abort_if($alreadyMember, 409, 'You are already a member of this household.');

        HouseholdMember::create([
            'household_id' => $invitation->household_id,
            'user_id' => $request->user()->id,
            'role' => $invitation->role,
            'can_view_all_finances' => false,
            'joined_at' => now(),
        ]);

        $invitation->update(['accepted_at' => now()]);

        $this->audit($request, 'household.invitation_accepted', $invitation, [], [
            'role' => $invitation->role,
            'user_id' => $request->user()->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'You joined '.$invitation->household->name.'.']);

        return to_route('dashboard');
    }
}
