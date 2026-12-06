<?php

namespace App\Http\Controllers;

use App\Enums\AccountType;
use App\Models\Account;
use App\Services\CurrencyExchange;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function index(Request $request, CurrencyExchange $exchange): Response
    {
        $household = $this->household($request);
        $accounts = $this->visibleAccounts($request->user(), $household)
            ->with(['member', 'holders'])
            ->orderBy('name')
            ->get()
            ->map(function (Account $account) use ($household, $exchange) {
                $balance = $account->balanceMinor();
                $owners = $this->accountOwners($account);

                return [
                    'id' => $account->id,
                    'name' => $account->name,
                    'institution' => $account->institution,
                    'type' => $account->type->value,
                    'type_label' => $account->type->label(),
                    'currency_code' => $account->currency_code,
                    'masked_number' => $account->masked_number,
                    'last4' => $account->lastFourDigits(),
                    'status' => $account->status,
                    'balance_minor' => $balance,
                    'base_balance_minor' => $exchange->convert($balance, $account->currency_code, $household->currency_code) ?? $balance,
                    'exchange_rate' => $exchange->rate($account->currency_code, $household->currency_code) ?? 1.0,
                    'is_liability' => $account->isLiability(),
                    'member' => $account->member->name,
                    'owners' => $owners,
                    'owners_label' => $this->ownersLabel($owners),
                    'is_joint' => count($owners) > 1,
                    'transactions_count' => $account->transactions()->count(),
                ];
            });

        return Inertia::render('accounts/index', [
            'accounts' => $accounts,
            'totals' => [
                'assets_minor' => $accounts->where('is_liability', false)->sum('base_balance_minor'),
                'liabilities_minor' => $accounts->where('is_liability', true)->sum('base_balance_minor'),
            ],
            'accountTypes' => AccountType::options(),
            'members' => $this->memberOptions($request, $household),
            'currencies' => $exchange->availableCurrencies($household->currency_code),
            'baseCurrency' => $household->currency_code,
        ]);
    }

    public function store(Request $request, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);
        $membership = $this->membership($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'institution' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::enum(AccountType::class)],
            'currency_code' => ['required', 'string', 'size:3', Rule::in($exchange->availableCurrencies($household->currency_code))],
            'masked_number' => ['nullable', 'string', 'max:40'],
            'opening_balance' => ['nullable', 'numeric'],
            'opening_balance_date' => ['nullable', 'date'],
            'member_id' => ['nullable', 'integer', Rule::exists('household_members', 'user_id')->where('household_id', $household->id)],
            'holder_ids' => ['nullable', 'array'],
            'holder_ids.*' => ['integer', Rule::exists('household_members', 'user_id')->where('household_id', $household->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $memberId = (int) ($validated['member_id'] ?? $request->user()->id);
        $holderIds = $validated['holder_ids'] ?? [];

        if (! $membership->can_view_all_finances) {
            abort_unless($memberId === $request->user()->id, 403);

            $holderIds = [$request->user()->id];
        }

        $account = Account::create([
            'household_id' => $household->id,
            'member_id' => $memberId,
            'name' => $validated['name'],
            'institution' => $validated['institution'] ?? null,
            'type' => $validated['type'],
            'currency_code' => strtoupper($validated['currency_code']),
            'masked_number' => $validated['masked_number'] ?? null,
            'opening_balance_minor' => Money::toMinor($validated['opening_balance'] ?? 0, $validated['currency_code']),
            'opening_balance_date' => $validated['opening_balance_date'] ?? now()->toDateString(),
            'status' => 'active',
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->syncAccountHolders($account, $memberId, $holderIds);

        $this->audit($request, 'account.created', $account, [], [
            'name' => $account->name,
            'type' => $account->type->value,
            'currency_code' => $account->currency_code,
            'member_id' => $memberId,
            'holder_ids' => $holderIds,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Account created.']);

        return to_route('accounts.index');
    }

    public function show(Request $request, Account $account): Response
    {
        $household = $this->household($request);
        $this->ensureAccountVisible($request->user(), $household, $account);

        $transactions = $account->transactions()
            ->with('category')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->through(fn ($transaction) => [
                'id' => $transaction->id,
                'date' => $transaction->transaction_date->format('d M Y'),
                'description' => $transaction->description,
                'category' => $transaction->category?->name ?? 'Uncategorised',
                'color' => $transaction->category?->color ?? '#94a3b8',
                'amount_minor' => $transaction->amount_minor,
                'direction' => $transaction->direction,
                'type' => $transaction->type->value,
                'status' => $transaction->status->value,
                'status_label' => $transaction->status->label(),
            ]);

        $owners = $this->accountOwners($account);

        return Inertia::render('accounts/show', [
            'account' => [
                'id' => $account->id,
                'name' => $account->name,
                'institution' => $account->institution,
                'type' => $account->type->value,
                'type_label' => $account->type->label(),
                'currency_code' => $account->currency_code,
                'masked_number' => $account->masked_number,
                'last4' => $account->lastFourDigits(),
                'status' => $account->status,
                'opening_balance_minor' => $account->opening_balance_minor,
                'opening_balance_date' => $account->opening_balance_date?->format('d M Y'),
                'balance_minor' => $account->balanceMinor(),
                'is_liability' => $account->isLiability(),
                'member' => $account->member->name,
                'member_id' => $account->member_id,
                'owners' => $owners,
                'owners_label' => $this->ownersLabel($owners),
                'is_joint' => count($owners) > 1,
                'can_manage_owners' => $this->canManageAccountAccess($request->user(), $household, $account),
                'notes' => $account->notes,
            ],
            'transactions' => $transactions,
            'accountTypes' => AccountType::options(),
            'members' => $this->memberOptions($request, $household),
        ]);
    }

    public function update(Request $request, Account $account, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);
        $this->ensureAccountVisible($request->user(), $household, $account);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'institution' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::enum(AccountType::class)],
            'currency_code' => ['required', 'string', 'size:3', Rule::in($exchange->availableCurrencies($household->currency_code))],
            'masked_number' => ['nullable', 'string', 'max:40'],
            'member_id' => ['nullable', 'integer', Rule::exists('household_members', 'user_id')->where('household_id', $household->id)],
            'holder_ids' => ['nullable', 'array'],
            'holder_ids.*' => ['integer', Rule::exists('household_members', 'user_id')->where('household_id', $household->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $canManageOwners = $this->canManageAccountAccess($request->user(), $household, $account);
        $primaryId = $canManageOwners
            ? (int) ($validated['member_id'] ?? $account->member_id)
            : $account->member_id;

        $old = $account->only(['name', 'institution', 'type', 'notes', 'member_id']);

        $account->update([
            'member_id' => $primaryId,
            'name' => $validated['name'],
            'institution' => $validated['institution'] ?? null,
            'type' => $validated['type'],
            'currency_code' => strtoupper($validated['currency_code']),
            'masked_number' => $validated['masked_number'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($canManageOwners) {
            $holderIds = $validated['holder_ids'] ?? [];

            if ($primaryId !== $old['member_id']) {
                $holderIds[] = $old['member_id'];
            }

            $this->syncAccountHolders($account, $primaryId, $holderIds);
        }

        $this->audit($request, 'account.updated', $account, $old, $account->only(['name', 'institution', 'type', 'notes', 'member_id']));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Account updated.']);

        return back();
    }

    public function archive(Request $request, Account $account): RedirectResponse
    {
        $household = $this->household($request);
        $this->ensureAccountVisible($request->user(), $household, $account);

        $account->update([
            'status' => $account->status === 'archived' ? 'active' : 'archived',
            'archived_at' => $account->status === 'archived' ? null : now(),
        ]);

        $this->audit($request, 'account.status_changed', $account, ['status' => $account->status], ['status' => $account->status]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $account->status === 'archived' ? 'Account archived.' : 'Account restored.',
        ]);

        return back();
    }
}
