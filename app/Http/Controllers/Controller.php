<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    protected function household(Request $request): Household
    {
        $household = $request->user()?->household();

        abort_if($household === null, 404, 'No household is configured for this account.');

        return $household;
    }

    protected function membership(Request $request): HouseholdMember
    {
        $membership = $this->household($request)->memberFor($request->user());

        abort_if($membership === null, 403);

        return $membership;
    }

    /**
     * @return HasMany<Account, Household>
     */
    protected function visibleAccounts(User $user, Household $household): HasMany
    {
        $membership = $household->memberFor($user);

        return $household->accounts()
            ->when(! $membership?->can_view_all_finances, function (Builder $query) use ($user) {
                $query->where('member_id', $user->id);
            });
    }

    protected function ensureAccountVisible(User $user, Household $household, Account $account): void
    {
        abort_unless($account->household_id === $household->id, 404);

        $membership = $household->memberFor($user);

        abort_unless(
            $account->member_id === $user->id || $membership?->can_view_all_finances,
            403,
            'You do not have access to this account.',
        );
    }

    /**
     * @return array<int, array{value: int, label: string, role: string, currency_code: string}>
     */
    protected function memberOptions(Request $request, Household $household): array
    {
        return $household->members()
            ->with('user')
            ->get()
            ->map(fn (HouseholdMember $member) => [
                'value' => $member->user_id,
                'label' => $member->user->name,
                'role' => $member->role->label(),
                'currency_code' => $member->resolvedCurrency(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    protected function audit(
        Request $request,
        string $action,
        ?Model $auditable = null,
        array $oldValues = [],
        array $newValues = [],
    ): void {
        AuditLog::record(
            $request->user()?->household(),
            $request->user(),
            $action,
            $auditable,
            $oldValues,
            $newValues,
        );
    }
}
