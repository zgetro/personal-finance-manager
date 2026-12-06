<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Licensing\LicenseException;
use App\Models\Plugin;
use App\Models\PluginDependency;
use App\Plugins\PluginManager;
use App\Services\ApiUsageLogger;
use App\Services\CurrencyExchange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PluginController extends Controller
{
    public function index(
        Request $request,
        PluginManager $manager,
        CurrencyExchange $exchange,
        ApiUsageLogger $usage,
    ): Response {
        $household = $this->household($request);
        $membership = $this->membership($request);

        $plugins = $manager->all()->map(function (Plugin $plugin) use ($manager, $exchange, $usage) {
            $dependencies = $manager->dependencies($plugin->key)
                ->map(fn (PluginDependency $dependency) => $this->dependencyPayload($dependency))
                ->values();

            return [
                'id' => $plugin->id,
                'key' => $plugin->key,
                'name' => $plugin->name,
                'description' => $plugin->description,
                'version' => $plugin->version,
                'provider' => $plugin->provider,
                'is_third_party' => $plugin->is_third_party,
                'is_enabled' => $plugin->is_enabled,
                'status' => $plugin->status,
                'status_message' => $plugin->status_message,
                'last_checked_at' => $plugin->last_checked_at?->format('d M Y, H:i'),
                'dependencies' => $dependencies,
                'usage' => $usage->summary($plugin->key),
                'last_rate_update' => $plugin->key === CurrencyExchange::PLUGIN_KEY
                    ? $exchange->lastUpdatedAt()?->format('d M Y, H:i')
                    : null,
                'stored_pairs' => $plugin->key === CurrencyExchange::PLUGIN_KEY
                    ? $exchange->storedPairCount()
                    : null,
            ];
        });

        return Inertia::render('settings/plugins', [
            'plugins' => $plugins,
            'canManage' => $membership->isAdmin(),
            'baseCurrency' => $household->currency_code,
            'supportedCurrencies' => $exchange->supportedCurrencyOptions(),
        ]);
    }

    public function toggle(Request $request, string $key, PluginManager $manager): RedirectResponse
    {
        abort_unless($this->membership($request)->isAdmin(), 403);

        $household = $this->household($request);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        try {
            $manager->setEnabled($key, (bool) $validated['enabled'], $household);
        } catch (LicenseException $exception) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);

            return back();
        }

        if ($validated['enabled']) {
            $manager->check($key);
        }

        $plugin = Plugin::query()->where('key', $key)->firstOrFail();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $plugin->is_enabled ? 'Plugin enabled.' : 'Plugin disabled.',
        ]);

        return back();
    }

    public function check(Request $request, string $key, PluginManager $manager): RedirectResponse
    {
        abort_unless($this->membership($request)->isAdmin(), 403);

        $plugin = $manager->check($key);

        Inertia::flash('toast', [
            'type' => $plugin->status === 'healthy' ? 'success' : 'warning',
            'message' => $plugin->status_message ?? 'Plugin status checked.',
        ]);

        return back();
    }

    public function storeDependencyKey(
        Request $request,
        string $key,
        string $dependency,
        PluginManager $manager,
    ): RedirectResponse {
        abort_unless($this->membership($request)->isAdmin(), 403);

        $validated = $request->validate([
            'api_key' => ['required', 'string', 'max:500'],
        ]);

        $manager->saveDependencyKey($key, $dependency, $validated['api_key']);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'API key saved. It is stored encrypted and never shown in full.',
        ]);

        return back();
    }

    public function destroyDependencyKey(
        Request $request,
        string $key,
        string $dependency,
        PluginManager $manager,
    ): RedirectResponse {
        abort_unless($this->membership($request)->isAdmin(), 403);

        $manager->clearDependencyKey($key, $dependency);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'API key removed.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    protected function dependencyPayload(PluginDependency $dependency): array
    {
        return [
            'key' => $dependency->key,
            'name' => $dependency->name,
            'provider' => $dependency->provider,
            'endpoint' => $dependency->endpoint,
            'is_third_party' => $dependency->is_third_party,
            'is_free' => $dependency->is_free,
            'requires_api_key' => $dependency->requires_api_key,
            'registration_url' => $dependency->registration_url,
            'docs_url' => $dependency->docs_url,
            'has_api_key' => $dependency->hasApiKey(),
            'api_key_hint' => $dependency->maskedApiKey(),
            'api_key_set_at' => $dependency->api_key_set_at?->format('d M Y, H:i'),
            'status' => $dependency->status,
            'status_message' => $dependency->status_message,
            'last_checked_at' => $dependency->last_checked_at?->format('d M Y, H:i'),
        ];
    }
}
