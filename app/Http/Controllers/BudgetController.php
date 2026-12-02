<?php

namespace App\Http\Controllers;

use App\Enums\BudgetPeriod;
use App\Models\Budget;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BudgetController extends Controller
{
    public function index(Request $request): Response
    {
        $household = $this->household($request);

        $budgets = $household->budgets()
            ->with(['category', 'member'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(function (Budget $budget) use ($household) {
                $spent = $budget->spentMinor();

                return [
                    'id' => $budget->id,
                    'name' => $budget->name,
                    'amount_minor' => $budget->amount_minor,
                    'spent_minor' => $spent,
                    'remaining_minor' => $budget->amount_minor - $spent,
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
                    'currency_code' => $household->currency_code,
                ];
            });

        return Inertia::render('budgets/index', [
            'budgets' => $budgets,
            'categories' => $household->categories()->where('type', 'expense')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'color']),
            'members' => $this->memberOptions($request, $household),
            'periods' => BudgetPeriod::options(),
            'baseCurrency' => $household->currency_code,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $household = $this->household($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'period' => ['required', Rule::enum(BudgetPeriod::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('household_id', $household->id)],
            'member_id' => ['nullable', 'integer', Rule::exists('household_members', 'user_id')->where('household_id', $household->id)],
        ]);

        $budget = Budget::create([
            'household_id' => $household->id,
            'member_id' => $validated['member_id'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'name' => $validated['name'],
            'amount_minor' => Money::toMinor($validated['amount'], $household->currency_code),
            'period' => $validated['period'],
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'] ?? null,
            'is_active' => true,
        ]);

        $this->audit($request, 'budget.created', $budget, [], ['name' => $budget->name, 'amount_minor' => $budget->amount_minor]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget created.']);

        return back();
    }

    public function update(Request $request, Budget $budget): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($budget->household_id === $household->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'period' => ['required', Rule::enum(BudgetPeriod::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('household_id', $household->id)],
            'is_active' => ['required', 'boolean'],
        ]);

        $old = $budget->only(['name', 'amount_minor', 'period', 'is_active']);
        $budget->update([
            'name' => $validated['name'],
            'amount_minor' => Money::toMinor($validated['amount'], $household->currency_code),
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
}
