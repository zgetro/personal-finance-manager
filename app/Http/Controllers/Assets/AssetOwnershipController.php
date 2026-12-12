<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetOwnership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AssetOwnershipController extends Controller
{
    public function store(Request $request, Asset $asset): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);

        $validated = $request->validate([
            'owner_type' => ['required', Rule::in(['member', 'business', 'other'])],
            'user_id' => [
                'nullable',
                'integer',
                Rule::requiredIf(fn () => $request->input('owner_type') === 'member'),
                Rule::exists('household_members', 'user_id')->where('household_id', $household->id),
            ],
            'owner_label' => [
                'nullable',
                'string',
                'max:160',
                Rule::requiredIf(fn () => $request->input('owner_type') !== 'member'),
            ],
            'percentage' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'basis' => ['required', Rule::in(['legal', 'beneficial', 'declared', 'other'])],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        $activeTotal = (float) $asset->ownerships()
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))
            ->sum('percentage');

        if ($activeTotal + (float) $validated['percentage'] > 100.01) {
            throw ValidationException::withMessages([
                'percentage' => 'Active ownership shares cannot exceed 100%. Currently allocated: '.$activeTotal.'%.',
            ]);
        }

        $ownership = AssetOwnership::create([
            'asset_id' => $asset->id,
            'owner_type' => $validated['owner_type'],
            'user_id' => $validated['owner_type'] === 'member' ? $validated['user_id'] : null,
            'owner_label' => $validated['owner_type'] === 'member' ? null : $validated['owner_label'],
            'percentage' => $validated['percentage'],
            'basis' => $validated['basis'],
            'effective_from' => $validated['effective_from'],
            'effective_to' => $validated['effective_to'] ?? null,
        ]);

        $this->audit($request, 'asset.ownership.changed', $asset, [], [
            'ownership_id' => $ownership->id,
            'percentage' => $ownership->percentage,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ownership share recorded.']);

        return back();
    }

    public function destroy(Request $request, Asset $asset, AssetOwnership $ownership): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);
        abort_unless($ownership->asset_id === $asset->id, 404);

        $ownership->delete();

        $this->audit($request, 'asset.ownership.changed', $asset, [
            'ownership_id' => $ownership->id,
            'percentage' => $ownership->percentage,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ownership share removed.']);

        return back();
    }
}
