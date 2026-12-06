<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Household;
use App\Models\InvestmentAsset;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FinanceReports
{
    public function __construct(protected CurrencyExchange $exchange) {}

    /**
     * @return array{income_minor: int, expenses_minor: int, net_minor: int, transaction_count: int}
     */
    public function summary(Household $household, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $rows = $this->settledTransactions($household)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('type, SUM(base_amount_minor) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $income = (int) ($rows['income'] ?? 0);
        $expenses = (int) (($rows['expense'] ?? 0) + ($rows['fee'] ?? 0));

        return [
            'income_minor' => $income,
            'expenses_minor' => $expenses,
            'net_minor' => $income - $expenses,
            'transaction_count' => $this->settledTransactions($household)
                ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
                ->count(),
        ];
    }

    /**
     * @return Collection<int, array{name: string, color: string, amount_minor: int, share: float}>
     */
    public function byCategory(Household $household, CarbonImmutable $start, CarbonImmutable $end, string $direction = 'expense'): Collection
    {
        $type = $direction === 'income' ? 'income' : 'expense';

        $rows = $this->settledTransactions($household)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->where('type', $type)
            ->selectRaw('category_id, SUM(base_amount_minor) as total')
            ->groupBy('category_id')
            ->orderByDesc('total')
            ->get();

        $total = (int) $rows->sum('total');

        $categories = $household->categories()->get()->keyBy('id');

        return $rows->map(function ($row) use ($categories, $total) {
            $category = $categories->get($row->category_id);

            return [
                'name' => $category?->name ?? 'Uncategorised',
                'color' => $category?->color ?? '#94a3b8',
                'amount_minor' => (int) $row->total,
                'share' => $total > 0 ? round((int) $row->total / $total * 100, 1) : 0.0,
            ];
        });
    }

    /**
     * @return array<int, array{label: string, income_minor: int, expenses_minor: int}>
     */
    public function monthlySeries(Household $household, int $months = 6): array
    {
        $series = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $start = now()->copy()->startOfMonth()->subMonths($i);
            $end = $start->copy()->endOfMonth();
            $summary = $this->summary($household, $start, $end);

            $series[] = [
                'label' => $start->format('M'),
                'income_minor' => $summary['income_minor'],
                'expenses_minor' => $summary['expenses_minor'],
            ];
        }

        return $series;
    }

    /**
     * @return array{assets_minor: int, liabilities_minor: int, investments_minor: int, net_worth_minor: int}
     */
    public function netWorth(Household $household): array
    {
        $assets = 0;
        $liabilities = 0;

        foreach ($household->accounts()->where('status', 'active')->get() as $account) {
            $balance = $account->balanceMinor();
            $baseBalance = $this->exchange->convert($balance, $account->currency_code, $household->currency_code) ?? $balance;

            if ($account->isLiability()) {
                $liabilities += max(0, $baseBalance);
            } else {
                $assets += $baseBalance;
            }
        }

        $investments = (int) InvestmentAsset::query()
            ->where('household_id', $household->id)
            ->get()
            ->sum(fn (InvestmentAsset $asset) => $this->exchange->convert(
                $asset->current_value_minor,
                $asset->currency_code,
                $household->currency_code,
            ) ?? $asset->current_value_minor);

        return [
            'assets_minor' => $assets,
            'liabilities_minor' => $liabilities,
            'investments_minor' => $investments,
            'net_worth_minor' => $assets + $investments - $liabilities,
        ];
    }

    /**
     * @return Collection<int, array{id: int, name: string, type: string, institution: string|null, currency_code: string, balance_minor: int, base_balance_minor: int, exchange_rate: float, is_liability: bool, member: string}>
     */
    public function accountSummaries(Household $household): Collection
    {
        return $household->accounts()
            ->with(['member', 'holders'])
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(function (Account $account) use ($household) {
                $balance = $account->balanceMinor();
                $owners = $account->holders->pluck('name')->values()->all();

                return [
                    'id' => $account->id,
                    'name' => $account->name,
                    'type' => $account->type->value,
                    'institution' => $account->institution,
                    'currency_code' => $account->currency_code,
                    'masked_number' => $account->masked_number,
                    'last4' => $account->lastFourDigits(),
                    'balance_minor' => $balance,
                    'base_balance_minor' => $this->exchange->convert($balance, $account->currency_code, $household->currency_code) ?? $balance,
                    'exchange_rate' => $this->exchange->rate($account->currency_code, $household->currency_code) ?? 1.0,
                    'is_liability' => $account->isLiability(),
                    'member' => $account->member->name,
                    'owners' => $owners === [] ? [$account->member->name] : $owners,
                ];
            });
    }

    /**
     * @return Collection<int, array{id: int, name: string, amount_minor: int, spent_minor: int, base_amount_minor: int, base_spent_minor: int, currency_code: string, percent: int, period: string}>
     */
    public function budgetProgress(Household $household): Collection
    {
        return $household->budgets()
            ->where('is_active', true)
            ->get()
            ->map(function (Budget $budget) use ($household) {
                $spent = $budget->spentMinor();
                $currency = $budget->resolvedCurrency();

                return [
                    'id' => $budget->id,
                    'name' => $budget->name,
                    'amount_minor' => $budget->amount_minor,
                    'spent_minor' => $spent,
                    'base_amount_minor' => $this->exchange->convert($budget->amount_minor, $currency, $household->currency_code) ?? $budget->amount_minor,
                    'base_spent_minor' => $this->exchange->convert($spent, $currency, $household->currency_code) ?? $spent,
                    'currency_code' => $currency,
                    'percent' => $budget->amount_minor > 0
                        ? (int) min(100, round($spent / $budget->amount_minor * 100))
                        : 0,
                    'period' => $budget->period->label(),
                ];
            });
    }

    /**
     * A per-currency view so foreign earners and multi-currency accounts add up
     * to the same base-currency totals shown in the report summary.
     *
     * @return array{transactions: Collection<int, array<string, mixed>>, holdings: Collection<int, array<string, mixed>>}
     */
    public function currencyBreakdown(Household $household, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $members = $household->members()->with('user')->get()->keyBy('user_id');

        $transactions = $this->settledTransactions($household)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('currency_code, member_id, COUNT(*) as transaction_count, SUM(amount_minor) as original_total, SUM(base_amount_minor) as base_total')
            ->groupBy('currency_code', 'member_id')
            ->orderByDesc('base_total')
            ->get()
            ->map(fn ($row) => [
                'member' => $members->get($row->member_id)?->user?->name ?? 'Unknown',
                'currency_code' => $row->currency_code,
                'original_total_minor' => (int) $row->original_total,
                'base_total_minor' => (int) $row->base_total,
                'transaction_count' => (int) $row->transaction_count,
                'exchange_rate' => $this->exchange->rate($row->currency_code, $household->currency_code) ?? 1.0,
            ]);

        $accounts = $household->accounts()
            ->where('status', 'active')
            ->get()
            ->groupBy('currency_code')
            ->map(fn (Collection $group, string $currency) => [
                'currency_code' => $currency,
                'accounts_minor' => (int) $group->sum(fn (Account $account) => $account->balanceMinor()),
                'base_total_minor' => (int) $group->sum(fn (Account $account) => $this->exchange->convert(
                    $account->balanceMinor(),
                    $account->currency_code,
                    $household->currency_code,
                ) ?? $account->balanceMinor()),
            ]);

        $investments = $household->investmentAssets()
            ->get()
            ->groupBy('currency_code')
            ->map(fn (Collection $group, string $currency) => [
                'currency_code' => $currency,
                'investments_minor' => (int) $group->sum('current_value_minor'),
                'base_total_minor' => (int) $group->sum(fn (InvestmentAsset $asset) => $this->exchange->convert(
                    $asset->current_value_minor,
                    $asset->currency_code,
                    $household->currency_code,
                ) ?? $asset->current_value_minor),
            ]);

        $holdings = $accounts->keys()
            ->merge($investments->keys())
            ->unique()
            ->map(function (string $currency) use ($accounts, $investments, $household) {
                $accountRow = $accounts->get($currency, []);
                $investmentRow = $investments->get($currency, []);

                return [
                    'currency_code' => $currency,
                    'accounts_minor' => (int) ($accountRow['accounts_minor'] ?? 0),
                    'investments_minor' => (int) ($investmentRow['investments_minor'] ?? 0),
                    'base_total_minor' => (int) ($accountRow['base_total_minor'] ?? 0) + (int) ($investmentRow['base_total_minor'] ?? 0),
                    'exchange_rate' => $this->exchange->rate($currency, $household->currency_code) ?? 1.0,
                ];
            })
            ->sortByDesc('base_total_minor')
            ->values();

        return [
            'transactions' => $transactions,
            'holdings' => $holdings,
        ];
    }

    /**
     * @return array{base_currency: string, plugin_enabled: bool, last_updated_at: string|null}
     */
    public function conversionMeta(Household $household): array
    {
        return [
            'base_currency' => $household->currency_code,
            'plugin_enabled' => $this->exchange->isEnabled(),
            'last_updated_at' => $this->exchange->lastUpdatedAt()?->format('d M Y, H:i'),
        ];
    }

    protected function settledTransactions(Household $household): Builder
    {
        return Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('status', ['verified', 'reconciled'])
            ->whereNotIn('type', ['transfer', 'investment']);
    }
}
