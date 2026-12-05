<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use App\Services\CurrencyExchange;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GoalController extends Controller
{
    public function index(Request $request, CurrencyExchange $exchange): Response
    {
        $household = $this->household($request);

        $goals = $household->goals()
            ->with(['member', 'contributions'])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END")
            ->orderByDesc('priority')
            ->get()
            ->map(function (Goal $goal) use ($household, $exchange) {
                $contributed = $goal->contributedMinor();

                return [
                    'id' => $goal->id,
                    'name' => $goal->name,
                    'description' => $goal->description,
                    'target_minor' => $goal->target_amount_minor,
                    'contributed_minor' => $contributed,
                    'remaining_minor' => $goal->remainingMinor(),
                    'base_target_minor' => $exchange->convert($goal->target_amount_minor, $goal->currency_code, $household->currency_code) ?? $goal->target_amount_minor,
                    'base_contributed_minor' => $exchange->convert($contributed, $goal->currency_code, $household->currency_code) ?? $contributed,
                    'percent' => $goal->progressPercent(),
                    'currency_code' => $goal->currency_code,
                    'start_date' => $goal->start_date->format('d M Y'),
                    'target_date' => $goal->target_date?->format('d M Y'),
                    'priority' => $goal->priority,
                    'status' => $goal->status,
                    'member' => $goal->member?->name,
                    'contributions' => $goal->contributions->sortByDesc('contributed_on')->take(5)->map(fn ($contribution) => [
                        'id' => $contribution->id,
                        'amount_minor' => $contribution->amount_minor,
                        'date' => $contribution->contributed_on->format('d M Y'),
                        'notes' => $contribution->notes,
                    ])->values(),
                ];
            });

        return Inertia::render('goals/index', [
            'goals' => $goals,
            'members' => $this->memberOptions($request, $household),
            'currencies' => $exchange->availableCurrencies($household->currency_code),
            'baseCurrency' => $household->currency_code,
            'priorities' => [
                ['value' => 'high', 'label' => 'High'],
                ['value' => 'medium', 'label' => 'Medium'],
                ['value' => 'low', 'label' => 'Low'],
            ],
        ]);
    }

    public function store(Request $request, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'target_amount' => ['required', 'numeric', 'gt:0'],
            'currency_code' => ['required', 'string', 'size:3', Rule::in($exchange->availableCurrencies($household->currency_code))],
            'start_date' => ['required', 'date'],
            'target_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
            'member_id' => ['nullable', 'integer', Rule::exists('household_members', 'user_id')->where('household_id', $household->id)],
        ]);

        $goal = Goal::create([
            'household_id' => $household->id,
            'member_id' => $validated['member_id'] ?? null,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'target_amount_minor' => Money::toMinor($validated['target_amount'], $validated['currency_code']),
            'currency_code' => strtoupper($validated['currency_code']),
            'start_date' => $validated['start_date'],
            'target_date' => $validated['target_date'] ?? null,
            'priority' => $validated['priority'],
            'status' => 'active',
        ]);

        $this->audit($request, 'goal.created', $goal, [], ['name' => $goal->name, 'target_amount_minor' => $goal->target_amount_minor]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Goal created.']);

        return back();
    }

    public function update(Request $request, Goal $goal): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($goal->household_id === $household->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'paused', 'completed'])],
        ]);

        $old = ['status' => $goal->status];
        $goal->update(['status' => $validated['status']]);
        $this->audit($request, 'goal.status_changed', $goal, $old, ['status' => $goal->status]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Goal updated.']);

        return back();
    }

    public function storeContribution(Request $request, Goal $goal): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($goal->household_id === $household->id, 404);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'contributed_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $contribution = $goal->contributions()->create([
            'user_id' => $request->user()->id,
            'amount_minor' => Money::toMinor($validated['amount'], $goal->currency_code),
            'contributed_on' => $validated['contributed_on'],
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit($request, 'goal.contribution_added', $goal, [], [
            'amount_minor' => $contribution->amount_minor,
            'contributed_on' => $contribution->contributed_on->toDateString(),
        ]);

        if ($goal->remainingMinor() === 0) {
            $goal->update(['status' => 'completed']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contribution recorded.']);

        return back();
    }

    public function destroy(Request $request, Goal $goal): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($goal->household_id === $household->id, 404);

        $this->audit($request, 'goal.deleted', $goal, ['name' => $goal->name]);
        $goal->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Goal deleted.']);

        return back();
    }
}
