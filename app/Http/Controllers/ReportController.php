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
        $members = $this->reportMembers($request, $household);
        $memberIds = $this->selectedMemberIds($request, $household);

        $summary = $reports->summary($household, $from, $to, $memberIds);
        $days = max(1, $from->diffInDays($to) + 1);
        $previous = $reports->summary($household, $from->copy()->subDays($days), $from->copy()->subDay(), $memberIds);

        $topMerchants = $this->settledTransactions($household, $from, $to, $memberIds)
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
            'members' => $members,
            'selectedMembers' => $memberIds,
            'expensesByCategory' => $reports->byCategory($household, $from, $to, 'expense', $memberIds),
            'incomeByCategory' => $reports->byCategory($household, $from, $to, 'income', $memberIds),
            'series' => $reports->monthlyMemberSeries($household, 6, $memberIds),
            'netWorth' => $reports->netWorth($household, $memberIds),
            'accounts' => $reports->accountSummaries($household, $memberIds),
            'budgets' => $reports->budgetProgress($household, $memberIds),
            'topMerchants' => $topMerchants,
            'currency' => $household->currency_code,
            'currencyBreakdown' => $reports->currencyBreakdown($household, $from, $to, $memberIds),
            'conversionMeta' => $reports->conversionMeta($household),
            'conversionNote' => 'Report totals convert every amount into '.$household->currency_code
                .' using the exchange rate stored with each transaction. Original amounts and currencies remain unchanged.',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $household = $this->household($request);
        [$from, $to, $label] = $this->period($request);
        $memberIds = $this->selectedMemberIds($request, $household);

        $transactions = $this->settledTransactions($household, $from, $to, $memberIds)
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

    /**
     * @return array<int, array{value: int, label: string, role: string, currency_code: string}>
     */
    protected function reportMembers(Request $request, Household $household): array
    {
        $members = $this->memberOptions($request, $household);

        if ($this->membership($request)->can_view_all_finances) {
            return $members;
        }

        return array_values(array_filter(
            $members,
            fn (array $member) => $member['value'] === $request->user()->id,
        ));
    }

    /**
     * The members currently in scope for the report. An empty list means the
     * whole household, which is the default "All members" view.
     *
     * @return array<int, int>
     */
    protected function selectedMemberIds(Request $request, Household $household): array
    {
        $householdMemberIds = $household->members()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (! $this->membership($request)->can_view_all_finances) {
            return [$request->user()->id];
        }

        $selected = collect($request->input('members', []))
            ->flatten()
            ->map(fn ($id) => (int) $id)
            ->intersect($householdMemberIds)
            ->unique()
            ->values()
            ->all();

        return count($selected) === count($householdMemberIds) ? [] : $selected;
    }

    /**
     * @param  array<int, int>  $memberIds
     */
    protected function settledTransactions(Household $household, CarbonImmutable $from, CarbonImmutable $to, array $memberIds = []): Builder
    {
        return Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('status', ['verified', 'reconciled'])
            ->whereNotIn('type', ['transfer', 'investment'])
            ->whereBetween('transaction_date', [$from->toDateString(), $to->toDateString()])
            ->when($memberIds !== [], fn (Builder $query) => $query->whereIn('member_id', $memberIds));
    }
}
