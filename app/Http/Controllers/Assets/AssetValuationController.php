<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetValuation;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AssetValuationController extends Controller
{
    public function store(Request $request, Asset $asset): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);

        $validated = $request->validate([
            'value' => ['required', 'numeric', 'min:0'],
            'effective_date' => ['required', 'date'],
            'method' => ['required', Rule::in(array_map('strval', array_keys((array) config('assets.valuation_methods'))))],
            'source' => ['nullable', 'string', 'max:160'],
            'confidence' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $approved = $this->membership($request)->isAdmin();

        $valuation = AssetValuation::create([
            'asset_id' => $asset->id,
            'value_minor' => Money::toMinor($validated['value'], $asset->currency_code),
            'currency_code' => $asset->currency_code,
            'effective_date' => $validated['effective_date'],
            'method' => $validated['method'],
            'source' => $validated['source'] ?? null,
            'confidence' => $validated['confidence'] ?? null,
            'status' => $approved ? AssetValuation::STATUS_APPROVED : AssetValuation::STATUS_PENDING,
            'notes' => $validated['notes'] ?? null,
            'submitted_by' => $request->user()->id,
            'reviewed_by' => $approved ? $request->user()->id : null,
            'reviewed_at' => $approved ? now() : null,
        ]);

        $this->audit(
            $request,
            $approved ? 'asset.valuation.approved' : 'asset.valuation.submitted',
            $asset,
            [],
            [
                'valuation_id' => $valuation->id,
                'value_minor' => $valuation->value_minor,
                'currency_code' => $valuation->currency_code,
                'effective_date' => $validated['effective_date'],
                'method' => $valuation->method,
            ],
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $approved
                ? 'Valuation approved. Only approved values affect net worth.'
                : 'Valuation submitted for review.',
        ]);

        return back();
    }

    public function approve(Request $request, Asset $asset, AssetValuation $valuation): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);
        abort_unless($valuation->asset_id === $asset->id, 404);
        abort_unless($this->membership($request)->isAdmin(), 403, 'Only household administrators can approve valuations.');

        $valuation->update([
            'status' => AssetValuation::STATUS_APPROVED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $this->audit($request, 'asset.valuation.approved', $asset, [], [
            'valuation_id' => $valuation->id,
            'value_minor' => $valuation->value_minor,
            'currency_code' => $valuation->currency_code,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Valuation approved.']);

        return back();
    }

    public function reject(Request $request, Asset $asset, AssetValuation $valuation): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);
        abort_unless($valuation->asset_id === $asset->id, 404);
        abort_unless($this->membership($request)->isAdmin(), 403, 'Only household administrators can reject valuations.');

        $valuation->update([
            'status' => AssetValuation::STATUS_REJECTED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $this->audit($request, 'asset.valuation.rejected', $asset, [], [
            'valuation_id' => $valuation->id,
            'value_minor' => $valuation->value_minor,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Valuation rejected.']);

        return back();
    }
}
