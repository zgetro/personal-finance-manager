<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Transaction;
use App\Services\FinanceReports;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request, FinanceReports $reports): Response
    {
        $household = $this->household($request);
        [$from, $to, $label] = $this->period($request);

        $summary = $reports->summary($household, $from, $to);
        $days = max(1, $from->diffInDays($to) + 1);
        $previous = $reports->summary($household, $from->copy()->subDays($days), $from->copy()->subDay());

        $topMerchants = $this->settledTransactions($household, $from, $to)
            ->whereNotNull('merchant')
            ->where('merchant', '!=', '')
            ->selectRaw('merchant, SUM(base_amount_minor) as total')
            ->groupBy('merchant')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn ($row) => ['merchant' => $row->merchant, 'amount_minor' => (int) $row->total]);

        return Inertia::render('reports/index', [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'label' => $label,
            ],
            'summary' => [
                ...$summary,
                'previous' => $previous,
                'currency_code' => $household->currency_code,
            ],
            'expensesByCategory' => $reports->byCategory($household, $from, $to, 'expense'),
            'incomeByCategory' => $reports->byCategory($household, $from, $to, 'income'),
            'series' => $reports->monthlySeries($household, 6),
            'netWorth' => $reports->netWorth($household),
            'accounts' => $reports->accountSummaries($household),
            'budgets' => $reports->budgetProgress($household),
            'topMerchants' => $topMerchants,
            'currency' => $household->currency_code,
            'currencyBreakdown' => $reports->currencyBreakdown($household, $from, $to),
            'conversionMeta' => $reports->conversionMeta($household),
            'conversionNote' => 'Report totals convert every amount into '.$household->currency_code
                .' using the exchange rate stored with each transaction. Original amounts and currencies remain unchanged.',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $household = $this->household($request);
        [$from, $to, $label] = $this->period($request);

        $transactions = $this->settledTransactions($household, $from, $to)
            ->with(['account', 'category', 'member'])
            ->orderBy('transaction_date')
            ->get();

        $filename = 'transactions-'.$from->toDateString().'-to-'.$to->toDateString().'.csv';

        return response()->streamDownload(function () use ($transactions, $household) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Transaction ID', 'Date', 'Member', 'Account', 'Description', 'Merchant',
                'Category', 'Type', 'Status', 'Direction', 'Amount', 'Currency', 'Base amount', 'Base currency',
            ]);

            foreach ($transactions as $transaction) {
                fputcsv($handle, [
                    $transaction->id,
                    $transaction->transaction_date->toDateString(),
                    $transaction->member->name,
                    $transaction->account->name,
                    $transaction->description,
                    $transaction->merchant,
                    $transaction->category?->name ?? 'Uncategorised',
                    $transaction->type->value,
                    $transaction->status->value,
                    $transaction->direction,
                    Money::format($transaction->amount_minor, $transaction->currency_code, false),
                    $transaction->currency_code,
                    Money::format($transaction->base_amount_minor ?? $transaction->amount_minor, $household->currency_code, false),
                    $household->currency_code,
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    protected function period(Request $request): array
    {
        $preset = (string) $request->string('preset');

        return match ($preset) {
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth(), 'Last month'],
            'last_3_months' => [now()->subMonths(2)->startOfMonth(), now()->endOfMonth(), 'Last 3 months'],
            'last_6_months' => [now()->subMonths(5)->startOfMonth(), now()->endOfMonth(), 'Last 6 months'],
            'this_year' => [now()->startOfYear(), now()->endOfYear(), 'This year'],
            'financial_year' => $this->financialYear(),
            default => [now()->startOfMonth(), now()->endOfMonth(), 'This month'],
        };
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    protected function financialYear(): array
    {
        $household = $this->household(request());
        $startMonth = $household->financial_year_start_month;
        $start = now()->month >= $startMonth
            ? now()->setMonth($startMonth)->startOfMonth()
            : now()->subYear()->setMonth($startMonth)->startOfMonth();

        return [$start, $start->copy()->addYear()->subDay(), 'Financial year '.$start->year.'-'.($start->year + 1)];
    }

    protected function settledTransactions(Household $household, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('status', ['verified', 'reconciled'])
            ->whereNotIn('type', ['transfer', 'investment'])
            ->whereBetween('transaction_date', [$from->toDateString(), $to->toDateString()]);
    }
}
