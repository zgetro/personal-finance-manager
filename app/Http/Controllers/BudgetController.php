<?php

namespace App\Http\Controllers;

use App\Enums\BudgetPeriod;
use App\Models\Budget;
use App\Models\Transaction;
use App\Services\CurrencyExchange;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BudgetController extends Controller
{
    public function index(Request $request, CurrencyExchange $exchange): Response
    {
        $household = $this->household($request);

        $budgets = $household->budgets()
            ->with(['category', 'member'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(function (Budget $budget) use ($household, $exchange) {
                $spent = $budget->spentMinor();
                $currency = $budget->resolvedCurrency();

                return [
                    'id' => $budget->id,
                    'name' => $budget->name,
                    'amount_minor' => $budget->amount_minor,
                    'spent_minor' => $spent,
                    'remaining_minor' => $budget->amount_minor - $spent,
                    'base_amount_minor' => $exchange->convert($budget->amount_minor, $currency, $household->currency_code) ?? $budget->amount_minor,
                    'base_spent_minor' => $exchange->convert($spent, $currency, $household->currency_code) ?? $spent,
                    'percent' => $budget->amount_minor > 0 ? (int) min(100, round($spent / $budget->amount_minor * 100)) : 0,
                    'period' => $budget->period->value,
                    'period_label' => $budget->period->label(),
                    'starts_on' => $budget->starts_on->format('d M Y'),
                    'starts_on_iso' => $budget->starts_on->toDateString(),
                    'ends_on' => $budget->ends_on?->format('d M Y'),
                    'ends_on_iso' => $budget->ends_on?->toDateString(),
                    'is_active' => $budget->is_active,
                    'category' => $budget->category?->name ?? 'All categories',
                    'category_id' => $budget->category_id,
                    'category_color' => $budget->category?->color ?? '#94a3b8',
                    'member' => $budget->member?->name,
                    'currency_code' => $budget->resolvedCurrency(),
                ];
            });

        return Inertia::render('budgets/index', [
            'budgets' => $budgets,
            'categories' => $household->categories()->where('type', 'expense')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'color']),
            'members' => $this->memberOptions($request, $household),
            'periods' => BudgetPeriod::options(),
            'currencies' => $exchange->availableCurrencies($household->currency_code),
            'baseCurrency' => $household->currency_code,
        ]);
    }

    public function store(Request $request, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency_code' => ['nullable', 'string', 'size:3', Rule::in($exchange->availableCurrencies($household->currency_code))],
            'period' => ['required', Rule::enum(BudgetPeriod::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('household_id', $household->id)],
            'member_id' => ['nullable', 'integer', Rule::exists('household_members', 'user_id')->where('household_id', $household->id)],
        ]);

        $currency = strtoupper($validated['currency_code'] ?? $household->currency_code);

        $budget = Budget::create([
            'household_id' => $household->id,
            'member_id' => $validated['member_id'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'name' => $validated['name'],
            'amount_minor' => Money::toMinor($validated['amount'], $currency),
            'currency_code' => $currency,
            'period' => $validated['period'],
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'] ?? null,
            'is_active' => true,
        ]);

        $this->audit($request, 'budget.created', $budget, [], ['name' => $budget->name, 'amount_minor' => $budget->amount_minor]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget created.']);

        return back();
    }

    public function update(Request $request, Budget $budget, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($budget->household_id === $household->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency_code' => ['nullable', 'string', 'size:3', Rule::in($exchange->availableCurrencies($household->currency_code))],
            'period' => ['required', Rule::enum(BudgetPeriod::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('household_id', $household->id)],
            'is_active' => ['required', 'boolean'],
        ]);

        $currency = strtoupper($validated['currency_code'] ?? $budget->resolvedCurrency());

        $old = $budget->only(['name', 'amount_minor', 'currency_code', 'period', 'is_active']);
        $budget->update([
            'name' => $validated['name'],
            'amount_minor' => Money::toMinor($validated['amount'], $currency),
            'currency_code' => $currency,
            'period' => $validated['period'],
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'is_active' => $validated['is_active'],
        ]);

        $this->audit($request, 'budget.updated', $budget, $old, $budget->only(['name', 'amount_minor', 'period', 'is_active']));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget updated.']);

        return back();
    }

    public function destroy(Request $request, Budget $budget): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($budget->household_id === $household->id, 404);

        $this->audit($request, 'budget.deleted', $budget, ['name' => $budget->name]);
        $budget->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget deleted.']);

        return back();
    }

    public function transactions(Request $request, Budget $budget): JsonResponse
    {
        $household = $this->household($request);
        abort_unless($budget->household_id === $household->id, 404);

        [$start, $end] = $budget->currentPeriod();
        $filterMemberId = $request->integer('member_id');

        $query = Transaction::query()
            ->where('household_id', $household->id)
            ->when($budget->member_id, fn ($q) => $q->where('member_id', $budget->member_id))
            ->when($budget->category_id, fn ($q) => $q->where('category_id', $budget->category_id))
            ->when($filterMemberId > 0, fn ($q) => $q->where('member_id', $filterMemberId))
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString()])
            ->where('type', 'expense')
            ->whereIn('status', ['verified', 'reconciled'])
            ->with(['member', 'category'])
            ->orderByDesc('transaction_date');

        $transactions = $query->get()->map(fn (Transaction $tx) => [
            'id' => $tx->id,
            'transaction_date' => $tx->transaction_date->format('d M Y'),
            'description' => $tx->description,
            'merchant' => $tx->merchant,
            'amount_minor' => $tx->amount_minor,
            'currency_code' => $tx->currency_code,
            'formatted_amount' => Money::format($tx->amount_minor, $tx->currency_code),
            'category' => $tx->category?->name ?? 'Uncategorized',
            'member_id' => $tx->member_id,
            'member_name' => $tx->member?->name ?? 'Unknown',
        ]);

        return response()->json([
            'transactions' => $transactions,
            'period_start' => $start->format('d M Y'),
            'period_end' => $end->format('d M Y'),
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $household = $this->household($request);
        $message = trim((string) $request->input('message', ''));

        $prevStart = now()->subMonth()->startOfMonth();
        $prevEnd = now()->subMonth()->endOfMonth();

        $prevExpenses = Transaction::query()
            ->where('household_id', $household->id)
            ->whereBetween('transaction_date', [$prevStart->toDateString(), $prevEnd->toDateString()])
            ->where('type', 'expense')
            ->whereIn('status', ['verified', 'reconciled'])
            ->with(['category', 'member'])
            ->get();

        $prevTotal = $prevExpenses->sum('base_amount_minor');
        $byCategory = $prevExpenses->groupBy(fn ($tx) => $tx->category?->name ?? 'Uncategorized')
            ->map(fn ($group) => $group->sum('base_amount_minor'));

        $budgets = $household->budgets()->with('category')->get();

        $recommendations = [];
        $recommendations[] = "Based on last month's spending (".Money::format($prevTotal, $household->currency_code).'), here is your planning guide for multiple budgets and existing cards:';

        foreach ($byCategory as $cat => $total) {
            $matchingBudget = $budgets->first(fn ($b) => ($b->category?->name ?? '') === cat);
            $formattedTotal = Money::format($total, $household->currency_code);
            if ($matchingBudget) {
                $budgetAmount = Money::format($matchingBudget->amount_minor, $matchingBudget->resolvedCurrency());
                if ($total > $matchingBudget->amount_minor) {
                    $recommendations[] = "⚠️ **Avoid overspending in {$cat}**: Last month you spent {$formattedTotal}, exceeding your budget of {$budgetAmount}.";
                } else {
                    $recommendations[] = "✅ **Keep {$cat}**: Last month you spent {$formattedTotal}, within your budget of {$budgetAmount}.";
                }
            } else {
                $recommendations[] = "💡 **Add Budget for {$cat}**: You spent {$formattedTotal} last month without a budget card. Consider adding one.";
            }
        }

        if ($message !== '') {
            $reply = "Regarding \"{$message}\": Reviewing your current budgets and past month spending, focus on controlling top categories and adding dedicated budget cards for recurring unbudgeted expenses.";
        } else {
            $reply = implode("\n\n", $recommendations);
        }

        return response()->json([
            'reply' => $reply,
            'previous_total' => $prevTotal,
            'recommendations' => $recommendations,
        ]);
    }
}
