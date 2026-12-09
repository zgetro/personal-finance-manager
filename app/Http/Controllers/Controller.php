<?php

namespace App\Http\Controllers;

use App\Enums\AccountHolderRole;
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
use Illuminate\Support\Collection;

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
                $query->where(function (Builder $query) use ($user) {
                    $query->where('member_id', $user->id)
                        ->orWhereHas('holders', fn (Builder $holders) => $holders->whereKey($user->id));
                });
            });
    }

    protected function ensureAccountVisible(User $user, Household $household, Account $account): void
    {
        abort_unless($account->household_id === $household->id, 404);

        $membership = $household->memberFor($user);

        abort_unless(
            $account->member_id === $user->id
                || $account->holders()->whereKey($user->id)->exists()
                || $membership?->can_view_all_finances,
            403,
            'You do not have access to this account.',
        );
    }

    protected function authorizeAiAdmin(Request $request): HouseholdMember
    {
        $membership = $this->membership($request);

        abort_unless($membership->canManageAiIntegrations(), 403, 'Only household administrators can manage AI integrations.');

        return $membership;
    }

    protected function authorizeAiUsage(Request $request): HouseholdMember
    {
        $membership = $this->membership($request);

        abort_unless($membership->canViewAiUsage(), 403, 'You do not have permission to view AI usage.');

        return $membership;
    }

    protected function authorizeAiReview(Request $request): HouseholdMember
    {
        $membership = $this->membership($request);

        abort_unless($membership->canReviewAiRules(), 403, 'You do not have permission to review AI rules.');

        return $membership;
    }

    protected function canManageAccountAccess(User $user, Household $household, Account $account): bool
    {
        return $account->member_id === $user->id
            || (bool) $household->memberFor($user)?->can_view_all_finances;
    }

    /**
     * @return Collection<int, array{id: int, name: string, institution: string|null, last4: string|null, currency_code: string}>
     */
    protected function accountOptions(User $user, Household $household, bool $activeOnly = false): Collection
    {
        return $this->visibleAccounts($user, $household)
            ->when($activeOnly, fn (Builder $query) => $query->where('status', 'active'))
            ->orderBy('name')
            ->get(['id', 'name', 'institution', 'masked_number', 'currency_code'])
            ->map(fn (Account $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'institution' => $account->institution,
                'last4' => $account->lastFourDigits(),
                'currency_code' => $account->currency_code,
            ])
            ->values();
    }

    /**
     * @return array<int, array{id: int, name: string, initials: string, role: string, is_primary: bool}>
     */
    protected function accountOwners(Account $account): array
    {
        if (! $account->relationLoaded('holders')) {
            $account->load('holders');
        }

        if ($account->holders->isEmpty()) {
            $member = $account->relationLoaded('member')
                ? $account->member
                : $account->member()->first();

            if ($member === null) {
                return [];
            }

            return [[
                'id' => $member->id,
                'name' => $member->name,
                'initials' => $this->personInitials($member->name),
                'role' => AccountHolderRole::Primary->value,
                'is_primary' => true,
            ]];
        }

        return $account->holders
            ->sortByDesc(fn (User $holder) => $holder->id === $account->member_id)
            ->map(fn (User $holder) => [
                'id' => $holder->id,
                'name' => $holder->name,
                'initials' => $this->personInitials($holder->name),
                'role' => $holder->pivot?->role ?? ($holder->id === $account->member_id ? AccountHolderRole::Primary->value : AccountHolderRole::Joint->value),
                'is_primary' => $holder->id === $account->member_id,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{name: string}>  $owners
     */
    protected function ownersLabel(array $owners): string
    {
        $names = array_map(fn (array $owner) => trim($owner['name']), $owners);

        if ($names === []) {
            return '—';
        }

        if (count($names) <= 2) {
            return implode(' & ', $names);
        }

        return $names[0].' & '.$names[1].' +'.(count($names) - 2);
    }

    /**
     * @param  array<int, int|string>  $holderIds
     */
    protected function syncAccountHolders(Account $account, int $primaryId, array $holderIds): void
    {
        $ids = collect($holderIds)
            ->push($primaryId)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $account->holders()->sync(
            $ids->mapWithKeys(fn (int $id) => [
                $id => [
                    'role' => $id === $primaryId
                        ? AccountHolderRole::Primary->value
                        : AccountHolderRole::Joint->value,
                ],
            ])->all(),
        );
    }

    protected function personInitials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials !== '' ? $initials : mb_strtoupper(mb_substr($name, 0, 2));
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
