<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use App\Models\InvestmentAsset;
use App\Models\Transaction;
use App\Services\CurrencyExchange;
use App\Services\FinanceReports;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, FinanceReports $reports): Response
    {
        $household = $this->household($request);
        $user = $request->user();
        $membership = $this->membership($request);
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();
        $previousStart = now()->copy()->subMonthNoOverflow()->startOfMonth();
        $previousEnd = now()->copy()->subMonthNoOverflow()->endOfMonth();

        $summary = $reports->summary($household, $monthStart, $monthEnd);
        $previous = $reports->summary($household, $previousStart, $previousEnd);
        $netWorth = $reports->netWorth($household);
        $series = $reports->monthlySeries($household, 6);

        $reviewQuery = Transaction::query()
            ->where('household_id', $household->id)
            ->when(! $membership->can_view_all_finances, fn ($query) => $query->where('member_id', $user->id))
            ->reviewQueue();

        $recentTransactions = Transaction::query()
            ->with(['category', 'account'])
            ->where('household_id', $household->id)
            ->when(! $membership->can_view_all_finances, fn ($query) => $query->where('member_id', $user->id))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'date' => $transaction->transaction_date->format('d M'),
                'description' => $transaction->description,
                'account' => $transaction->account->name,
                'category' => $transaction->category?->name ?? 'Uncategorised',
                'color' => $transaction->category?->color ?? '#94a3b8',
                'amount_minor' => $transaction->amount_minor,
                'direction' => $transaction->direction,
                'status' => $transaction->status->label(),
                'status_value' => $transaction->status->value,
                'type' => $transaction->type->value,
            ]);

        $goals = Goal::query()
            ->with('contributions')
            ->where('household_id', $household->id)
            ->where('status', 'active')
            ->orderByDesc('priority')
            ->limit(3)
            ->get()
            ->map(fn (Goal $goal) => [
                'id' => $goal->id,
                'name' => $goal->name,
                'target_minor' => $goal->target_amount_minor,
                'contributed_minor' => $goal->contributedMinor(),
                'percent' => $goal->progressPercent(),
                'currency_code' => $goal->currency_code,
                'target_date' => $goal->target_date?->format('M Y'),
            ]);

        $investments = InvestmentAsset::query()
            ->where('household_id', $household->id)
            ->get();

        $convertedInvestmentValue = (int) $investments->sum(fn (InvestmentAsset $asset) => app(CurrencyExchange::class)->convert(
            $asset->current_value_minor,
            $asset->currency_code,
            $household->currency_code,
        ) ?? $asset->current_value_minor);

        $maxMonthly = collect($series)->max(fn ($row) => max($row['income_minor'], $row['expenses_minor'])) ?: 1;

        return Inertia::render('dashboard', [
            'household' => [
                'name' => $household->name,
                'currency_code' => $household->currency_code,
                'country_code' => $household->country_code,
                'timezone' => $household->timezone,
            ],
            'member' => [
                'name' => $user->name,
                'role' => $membership->role->label(),
                'can_view_all_finances' => $membership->can_view_all_finances,
            ],
            'summary' => [
                ...$summary,
                'previous' => $previous,
                'currency_code' => $household->currency_code,
                'formatted' => [
                    'income' => Money::format($summary['income_minor'], $household->currency_code),
                    'expenses' => Money::format($summary['expenses_minor'], $household->currency_code),
                    'net' => Money::format($summary['net_minor'], $household->currency_code),
                ],
            ],
            'netWorth' => [
                ...$netWorth,
                'formatted' => [
                    'net_worth' => Money::format($netWorth['net_worth_minor'], $household->currency_code),
                    'assets' => Money::format($netWorth['assets_minor'], $household->currency_code),
                    'liabilities' => Money::format($netWorth['liabilities_minor'], $household->currency_code),
                    'investments' => Money::format($netWorth['investments_minor'], $household->currency_code),
                ],
            ],
            'series' => $series,
            'maxMonthly' => $maxMonthly,
            'accounts' => $reports->accountSummaries($household),
            'reviewCount' => $reviewQuery->count(),
            'recentTransactions' => $recentTransactions,
            'budgets' => $reports->budgetProgress($household)->take(4)->values(),
            'goals' => $goals,
            'expensesByCategory' => $reports->byCategory($household, $monthStart, $monthEnd)->take(6)->values(),
            'investmentSummary' => [
                'value_minor' => $convertedInvestmentValue,
                'count' => $investments->count(),
                'gain_loss_minor' => (int) $investments->sum(fn (InvestmentAsset $asset) => app(CurrencyExchange::class)->convert(
                    $asset->gainLossMinor(),
                    $asset->currency_code,
                    $household->currency_code,
                ) ?? $asset->gainLossMinor()),
            ],
        ]);
    }
}
