<?php

namespace App\Http\Controllers;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Transaction;
use App\Services\CurrencyExchange;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TransactionController extends Controller
{
    public function index(Request $request): Response
    {
        $household = $this->household($request);
        $membership = $this->membership($request);

        $base = Transaction::query()
            ->where('household_id', $household->id)
            ->when(! $membership->can_view_all_finances, fn (Builder $query) => $query->where('member_id', $request->user()->id));

        $this->applyFilters($base, $request);

        $totals = [
            'income_minor' => (int) (clone $base)->where('type', TransactionType::Income->value)->sum('base_amount_minor'),
            'expenses_minor' => (int) (clone $base)->whereIn('type', [TransactionType::Expense->value, TransactionType::Fee->value])->sum('base_amount_minor'),
            'pending' => (clone $base)->reviewQueue()->count(),
        ];

        $transactions = $base
            ->with(['category', 'account', 'member'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'date' => $transaction->transaction_date->format('d M Y'),
                'description' => $transaction->description,
                'merchant' => $transaction->merchant,
                'account' => $transaction->account->name,
                'account_last4' => $transaction->account->lastFourDigits(),
                'account_id' => $transaction->account_id,
                'member' => $transaction->member->name,
                'category' => $transaction->category?->name ?? 'Uncategorised',
                'category_id' => $transaction->category_id,
                'color' => $transaction->category?->color ?? '#94a3b8',
                'amount_minor' => $transaction->amount_minor,
                'currency_code' => $transaction->currency_code,
                'direction' => $transaction->direction,
                'type' => $transaction->type->value,
                'type_label' => $transaction->type->label(),
                'status' => $transaction->status->value,
                'status_label' => $transaction->status->label(),
                'suggested_category' => $transaction->suggestedCategory?->name,
                'suggestion_confidence' => $transaction->suggestion_confidence,
                'suggestion_source' => $transaction->suggestion_source,
            ]);

        return Inertia::render('transactions/index', [
            'transactions' => $transactions,
            'totals' => $totals,
            'filters' => $request->only(['q', 'account_id', 'category_id', 'status', 'type', 'from', 'to', 'member_id']),
            'accounts' => $this->accountOptions($request->user(), $household),
            'categories' => $household->categories()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type', 'color']),
            'members' => $this->memberOptions($request, $household),
            'types' => TransactionType::options(),
            'statuses' => TransactionStatus::options(),
            'baseCurrency' => $household->currency_code,
        ]);
    }

    public function store(Request $request, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);
        $this->membership($request);

        $validated = $request->validate([
            'account_id' => ['required', 'integer'],
            'type' => ['required', Rule::enum(TransactionType::class)],
            'transaction_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'merchant' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'direction' => ['required', Rule::in(['debit', 'credit'])],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('household_id', $household->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'target_account_id' => ['nullable', 'integer'],
        ]);

        $account = $this->visibleAccounts($request->user(), $household)->whereKey($validated['account_id'])->firstOrFail();
        $type = TransactionType::from($validated['type']);
        $amountMinor = Money::toMinor($validated['amount'], $account->currency_code);
        $baseAmountMinor = $exchange->convert($amountMinor, $account->currency_code, $household->currency_code)
            ?? $amountMinor;
        $exchangeRate = $exchange->rate($account->currency_code, $household->currency_code) ?? 1.0;
        $categoryId = $validated['category_id'] ?? null;

        if ($type === TransactionType::Transfer) {
            abort_unless($account->type !== null, 422);
            $target = $this->visibleAccounts($request->user(), $household)
                ->whereKey($validated['target_account_id'] ?? 0)
                ->first();

            abort_if($target === null, 422, 'Choose a destination account for the transfer.');
            abort_if($target->id === $account->id, 422, 'Choose two different accounts.');

            $groupId = (string) Str::uuid();
            $transferCategory = Category::query()
                ->where('household_id', $household->id)
                ->where('type', TransactionType::Transfer->value)
                ->first();

            $targetAmountMinor = $account->currency_code === $target->currency_code
                ? $amountMinor
                : ($exchange->convert($amountMinor, $account->currency_code, $target->currency_code) ?? $amountMinor);
            $targetBaseMinor = $exchange->convert($targetAmountMinor, $target->currency_code, $household->currency_code)
                ?? $targetAmountMinor;
            $targetExchangeRate = $exchange->rate($target->currency_code, $household->currency_code) ?? 1.0;

            $out = Transaction::create([
                'household_id' => $household->id,
                'account_id' => $account->id,
                'member_id' => $account->member_id,
                'category_id' => $transferCategory?->id,
                'transaction_date' => $validated['transaction_date'],
                'description' => $validated['description'],
                'amount_minor' => $amountMinor,
                'base_amount_minor' => $baseAmountMinor,
                'exchange_rate' => $exchangeRate,
                'currency_code' => $account->currency_code,
                'direction' => 'debit',
                'type' => TransactionType::Transfer,
                'status' => TransactionStatus::Verified,
                'notes' => $validated['notes'] ?? null,
                'transfer_group' => $groupId,
                'created_by' => $request->user()->id,
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);

            $in = Transaction::create([
                'household_id' => $household->id,
                'account_id' => $target->id,
                'member_id' => $target->member_id,
                'category_id' => $transferCategory?->id,
                'transaction_date' => $validated['transaction_date'],
                'description' => $validated['description'],
                'amount_minor' => $targetAmountMinor,
                'base_amount_minor' => $targetBaseMinor,
                'exchange_rate' => $targetExchangeRate,
                'currency_code' => $target->currency_code,
                'direction' => 'credit',
                'type' => TransactionType::Transfer,
                'status' => TransactionStatus::Verified,
                'notes' => $validated['notes'] ?? null,
                'transfer_group' => $groupId,
                'related_transaction_id' => $out->id,
                'created_by' => $request->user()->id,
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);

            $out->update(['related_transaction_id' => $in->id]);

            $this->audit($request, 'transaction.created', $out, [], ['description' => $out->description, 'type' => 'transfer']);

            Inertia::flash('toast', ['type' => 'success', 'message' => 'Transfer recorded across both accounts.']);

            return to_route('transactions.index');
        }

        $transaction = Transaction::create([
            'household_id' => $household->id,
            'account_id' => $account->id,
            'member_id' => $account->member_id,
            'category_id' => $categoryId,
            'transaction_date' => $validated['transaction_date'],
            'description' => $validated['description'],
            'merchant' => $validated['merchant'] ?? null,
            'amount_minor' => $amountMinor,
            'base_amount_minor' => $baseAmountMinor,
            'exchange_rate' => $exchangeRate,
            'currency_code' => $account->currency_code,
            'direction' => $validated['direction'],
            'type' => $type,
            'status' => TransactionStatus::Verified,
            'notes' => $validated['notes'] ?? null,
            'fingerprint' => sha1(implode('|', [
                $account->id,
                $validated['transaction_date'],
                $amountMinor,
                $validated['direction'],
                strtolower($validated['description']),
            ])),
            'created_by' => $request->user()->id,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        $this->audit($request, 'transaction.created', $transaction, [], [
            'description' => $transaction->description,
            'amount_minor' => $transaction->amount_minor,
            'type' => $transaction->type->value,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transaction recorded.']);

        return to_route('transactions.index');
    }

    public function show(Request $request, Transaction $transaction): Response
    {
        $this->authorize('view', $transaction);

        $transaction->load(['account', 'category', 'member', 'suggestedCategory', 'verifiedBy', 'createdBy', 'splits.category']);

        $history = AuditLog::query()
            ->with('user')
            ->where('auditable_type', $transaction->getMorphClass())
            ->where('auditable_id', $transaction->id)
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'user' => $log->user?->name ?? 'System',
                'at' => $log->created_at->format('d M Y, H:i'),
                'old' => $log->old_values,
                'new' => $log->new_values,
            ]);

        return Inertia::render('transactions/show', [
            'transaction' => [
                'id' => $transaction->id,
                'date' => $transaction->transaction_date->format('d M Y'),
                'date_iso' => $transaction->transaction_date->toDateString(),
                'value_date' => $transaction->value_date?->format('d M Y'),
                'description' => $transaction->description,
                'merchant' => $transaction->merchant,
                'amount_minor' => $transaction->amount_minor,
                'base_amount_minor' => $transaction->base_amount_minor,
                'currency_code' => $transaction->currency_code,
                'direction' => $transaction->direction,
                'type' => $transaction->type->value,
                'type_label' => $transaction->type->label(),
                'status' => $transaction->status->value,
                'status_label' => $transaction->status->label(),
                'category' => $transaction->category?->name ?? 'Uncategorised',
                'category_id' => $transaction->category_id,
                'suggested_category' => $transaction->suggestedCategory?->name,
                'suggestion_confidence' => $transaction->suggestion_confidence,
                'suggestion_source' => $transaction->suggestion_source,
                'account' => [
                    'id' => $transaction->account->id,
                    'name' => $transaction->account->name,
                    'last4' => $transaction->account->lastFourDigits(),
                    'currency_code' => $transaction->account->currency_code,
                ],
                'member' => $transaction->member->name,
                'notes' => $transaction->notes,
                'reference' => $transaction->external_reference,
                'verified_by' => $transaction->verifiedBy?->name,
                'verified_at' => $transaction->verified_at?->format('d M Y, H:i'),
                'created_by' => $transaction->createdBy?->name,
                'created_at' => $transaction->created_at->format('d M Y, H:i'),
                'transfer_group' => $transaction->transfer_group,
                'splits' => $transaction->splits->map(fn ($split) => [
                    'id' => $split->id,
                    'category' => $split->category?->name ?? 'Uncategorised',
                    'description' => $split->description,
                    'amount_minor' => $split->amount_minor,
                ]),
            ],
            'history' => $history,
            'categories' => $this->household($request)->categories()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type', 'color']),
        ]);
    }

    public function update(Request $request, Transaction $transaction, CurrencyExchange $exchange): RedirectResponse
    {
        $this->authorize('update', $transaction);
        $household = $this->household($request);

        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('household_id', $household->id)],
            'type' => ['required', Rule::enum(TransactionType::class)],
            'description' => ['required', 'string', 'max:255'],
            'merchant' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'direction' => ['required', Rule::in(['debit', 'credit'])],
            'transaction_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $old = $transaction->only(['category_id', 'type', 'description', 'merchant', 'amount_minor', 'direction', 'transaction_date', 'notes']);

        $amountMinor = Money::toMinor($validated['amount'], $transaction->currency_code);
        $baseAmountMinor = $exchange->convert($amountMinor, $transaction->currency_code, $household->currency_code)
            ?? $amountMinor;
        $exchangeRate = $exchange->rate($transaction->currency_code, $household->currency_code) ?? 1.0;

        $transaction->update([
            'category_id' => $validated['category_id'] ?? null,
            'type' => $validated['type'],
            'description' => $validated['description'],
            'merchant' => $validated['merchant'] ?? null,
            'amount_minor' => $amountMinor,
            'base_amount_minor' => $baseAmountMinor,
            'exchange_rate' => $exchangeRate,
            'direction' => $validated['direction'],
            'transaction_date' => $validated['transaction_date'],
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit($request, 'transaction.updated', $transaction, $old, [
            'category_id' => $transaction->category_id,
            'type' => $transaction->type->value,
            'description' => $transaction->description,
            'merchant' => $transaction->merchant,
            'amount_minor' => $transaction->amount_minor,
            'direction' => $transaction->direction,
            'transaction_date' => $transaction->transaction_date->toDateString(),
            'notes' => $transaction->notes,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transaction updated and change recorded in the audit trail.']);

        return back();
    }

    public function verify(Request $request, Transaction $transaction): RedirectResponse
    {
        $this->authorize('update', $transaction);

        $this->markVerified($request, $transaction);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transaction verified.']);

        return back();
    }

    public function reject(Request $request, Transaction $transaction): RedirectResponse
    {
        $this->authorize('update', $transaction);

        $transaction->update(['status' => TransactionStatus::Rejected]);
        $this->audit($request, 'transaction.rejected', $transaction, ['status' => 'verified'], ['status' => 'rejected']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transaction rejected.']);

        return back();
    }

    public function bulkVerify(Request $request): RedirectResponse
    {
        $household = $this->household($request);
        $membership = $this->membership($request);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $transactions = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('id', $validated['ids'])
            ->when(! $membership->can_view_all_finances, fn (Builder $query) => $query->where('member_id', $request->user()->id))
            ->get();

        foreach ($transactions as $transaction) {
            $this->markVerified($request, $transaction);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $transactions->count().' transaction(s) verified.',
        ]);

        return back();
    }

    public function destroy(Request $request, Transaction $transaction): RedirectResponse
    {
        $this->authorize('delete', $transaction);

        $this->audit($request, 'transaction.deleted', $transaction, [
            'description' => $transaction->description,
            'amount_minor' => $transaction->amount_minor,
            'status' => $transaction->status->value,
        ]);

        $transaction->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transaction deleted.']);

        return to_route('transactions.index');
    }

    protected function markVerified(Request $request, Transaction $transaction): void
    {
        $old = ['status' => $transaction->status->value];

        $transaction->update([
            'status' => TransactionStatus::Verified,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
            'category_id' => $transaction->category_id ?? $transaction->suggested_category_id,
        ]);

        $this->audit($request, 'transaction.verified', $transaction, $old, ['status' => 'verified']);
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        $query
            ->when($request->filled('q'), function (Builder $query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(function (Builder $query) use ($term) {
                    $query->where('description', 'like', $term)
                        ->orWhere('merchant', 'like', $term);
                });
            })
            ->when($request->filled('account_id'), fn (Builder $query) => $query->where('account_id', $request->integer('account_id')))
            ->when($request->filled('category_id'), fn (Builder $query) => $query->where('category_id', $request->integer('category_id')))
            ->when($request->filled('member_id'), fn (Builder $query) => $query->where('member_id', $request->integer('member_id')))
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->string('status')))
            ->when($request->filled('type'), fn (Builder $query) => $query->where('type', $request->string('type')))
            ->when($request->filled('from'), fn (Builder $query) => $query->where('transaction_date', '>=', Carbon::parse($request->date('from'))->toDateString()))
            ->when($request->filled('to'), fn (Builder $query) => $query->where('transaction_date', '<=', Carbon::parse($request->date('to'))->toDateString()));
    }
}
