<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Transaction;
use App\Services\FinanceReports;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $token = $request->attributes->get('api_token');
        $household = $request->user()->household();

        return response()->json([
            'data' => [
                'user' => [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                ],
                'household' => $household ? [
                    'id' => $household->id,
                    'name' => $household->name,
                    'currency_code' => $household->currency_code,
                    'country_code' => $household->country_code,
                ] : null,
                'token' => [
                    'name' => $token?->name,
                    'abilities' => $token?->abilities,
                ],
            ],
        ]);
    }

    public function accounts(Request $request): JsonResponse
    {
        $this->ensureAbility($request, 'read');
        $household = $this->household($request);

        $accounts = $this->visibleAccounts($request->user(), $household)
            ->with(['member', 'holders'])
            ->get()
            ->map(fn (Account $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'institution' => $account->institution,
                'type' => $account->type->value,
                'currency_code' => $account->currency_code,
                'masked_number' => $account->masked_number,
                'last4' => $account->lastFourDigits(),
                'balance_minor' => $account->balanceMinor(),
                'balance_formatted' => Money::format($account->balanceMinor(), $account->currency_code),
                'is_liability' => $account->isLiability(),
                'member' => $account->member->name,
                'owners' => $this->accountOwners($account),
            ]);

        return response()->json(['data' => $accounts]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $this->ensureAbility($request, 'read');
        $household = $this->household($request);
        $membership = $this->membership($request);

        $query = Transaction::query()
            ->with(['category', 'account'])
            ->where('household_id', $household->id)
            ->when(! $membership->can_view_all_finances, fn (Builder $query) => $query->where('member_id', $request->user()->id))
            ->when($request->filled('account_id'), fn (Builder $query) => $query->where('account_id', $request->integer('account_id')))
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->string('status')))
            ->when($request->filled('from'), fn (Builder $query) => $query->where('transaction_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn (Builder $query) => $query->where('transaction_date', '<=', $request->date('to')))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->cursorPaginate(50);

        return response()->json([
            'data' => collect($query->items())->map(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'date' => $transaction->transaction_date->toDateString(),
                'description' => $transaction->description,
                'merchant' => $transaction->merchant,
                'amount_minor' => $transaction->amount_minor,
                'currency_code' => $transaction->currency_code,
                'direction' => $transaction->direction,
                'type' => $transaction->type->value,
                'status' => $transaction->status->value,
                'category' => $transaction->category?->name,
                'account' => $transaction->account->name,
            ]),
            'next_cursor' => $query->nextCursor()?->encode(),
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        $this->ensureAbility($request, 'read');
        $household = $this->household($request);

        return response()->json([
            'data' => $household->categories()
                ->where('is_active', true)
                ->orderBy('type')
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'color'])
                ->map(fn ($category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'type' => $category->type->value,
                    'color' => $category->color,
                ]),
        ]);
    }

    public function cashFlow(Request $request, FinanceReports $reports): JsonResponse
    {
        $this->ensureAbility($request, 'read');
        $household = $this->household($request);

        $summary = $reports->summary($household, now()->startOfMonth(), now()->endOfMonth());

        return response()->json([
            'data' => [
                ...$summary,
                'currency_code' => $household->currency_code,
                'period' => [
                    'from' => now()->startOfMonth()->toDateString(),
                    'to' => now()->endOfMonth()->toDateString(),
                ],
                'series' => $reports->monthlySeries($household, 6),
            ],
        ]);
    }

    protected function ensureAbility(Request $request, string $ability): void
    {
        $token = $request->attributes->get('api_token');

        abort_unless($token?->can($ability), 403, 'This token does not have the required ability.');
    }
}
