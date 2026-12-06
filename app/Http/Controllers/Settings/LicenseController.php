<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Licensing\LicenseException;
use App\Licensing\LicenseManager;
use App\Models\Plugin;
use App\Plugins\PluginManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LicenseController extends Controller
{
    public function index(Request $request, LicenseManager $licenses, PluginManager $plugins): Response
    {
        $household = $this->household($request);
        $membership = $this->membership($request);

        $summary = $licenses->summary($household);
        $entitlements = collect($summary['modules'] ?? [])->keyBy('key');

        $modules = $plugins->all()
            ->map(function (Plugin $plugin) use ($licenses, $entitlements) {
                $policy = $licenses->policyFor($plugin->key);
                $entitlement = $entitlements->get($plugin->key);
                $term = $policy['term'] ?? null;

                return [
                    'key' => $plugin->key,
                    'name' => $plugin->name,
                    'description' => $plugin->description,
                    'version' => $plugin->version,
                    'license_required' => $policy['required'] ?? false,
                    'term' => $term?->value,
                    'term_label' => $term?->label(),
                    'entitled' => $entitlement !== null && $entitlement['status'] === 'active',
                    'entitlement' => $entitlement,
                    'is_enabled' => $plugin->is_enabled,
                ];
            })
            ->values();

        return Inertia::render('settings/license', [
            'configured' => $licenses->isConfigured(),
            'install_id' => $licenses->installId(),
            'can_manage' => $membership->isAdmin(),
            'license' => $summary,
            'modules' => $modules,
        ]);
    }

    public function store(Request $request, LicenseManager $licenses): RedirectResponse
    {
        abort_unless($this->membership($request)->isAdmin(), 403);

        $validated = $request->validate([
            'activation_key' => ['required', 'string', 'max:20000'],
        ]);

        try {
            $license = $licenses->activate(
                $validated['activation_key'],
                $this->household($request),
                $request->user(),
            );
        } catch (LicenseException $exception) {
            throw ValidationException::withMessages([
                'activation_key' => $exception->getMessage(),
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'License activated. '.$license->entitlements->count().' module(s) unlocked.',
        ]);

        return back();
    }

    public function destroy(Request $request, LicenseManager $licenses): RedirectResponse
    {
        abort_unless($this->membership($request)->isAdmin(), 403);

        $licenses->deactivate($this->household($request), $request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'License deactivated. Licensed modules are now locked.',
        ]);

        return back();
    }
}
