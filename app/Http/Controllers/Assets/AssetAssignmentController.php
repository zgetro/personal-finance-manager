<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AssetAssignmentController extends Controller
{
    public function store(Request $request, Asset $asset): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);

        $validated = $request->validate([
            'role' => ['required', Rule::in(['driver', 'user', 'custodian', 'tenant'])],
            'user_id' => [
                'nullable',
                'integer',
                Rule::exists('household_members', 'user_id')->where('household_id', $household->id),
            ],
            'assignee_name' => [
                'nullable',
                'string',
                'max:160',
                Rule::requiredIf(fn () => blank($request->input('user_id'))),
            ],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $assignment = AssetAssignment::create([
            'asset_id' => $asset->id,
            'role' => $validated['role'],
            'user_id' => $validated['user_id'] ?? null,
            'assignee_name' => blank($validated['user_id'] ?? null) ? ($validated['assignee_name'] ?? null) : null,
            'effective_from' => $validated['effective_from'],
            'effective_to' => $validated['effective_to'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit($request, 'asset.assignment.changed', $asset, [], [
            'assignment_id' => $assignment->id,
            'role' => $assignment->role,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Assignment recorded.']);

        return back();
    }

    public function destroy(Request $request, Asset $asset, AssetAssignment $assignment): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);
        abort_unless($assignment->asset_id === $asset->id, 404);

        $assignment->delete();

        $this->audit($request, 'asset.assignment.changed', $asset, [
            'assignment_id' => $assignment->id,
            'role' => $assignment->role,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Assignment removed.']);

        return back();
    }
}
