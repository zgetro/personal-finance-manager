<?php

namespace App\Http\Middleware;

use App\Plugins\AssetsNetWorthPlugin;
use App\Plugins\BackupSnapshotPlugin;
use App\Plugins\PluginManager;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $household = $request->user()?->household();
        $membership = $household && $request->user()
            ? $household->memberFor($request->user())
            : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'ai' => [
                'configured' => $household?->hasAiProviderConfigured() ?? false,
                'can_manage' => (bool) $membership?->canManageAiIntegrations(),
                'can_review' => (bool) $membership?->canReviewAiRules(),
                'can_view_usage' => (bool) $membership?->canViewAiUsage(),
            ],
            'household' => $household ? [
                'id' => $household->id,
                'name' => $household->name,
                'currency_code' => $household->currency_code,
                'country_code' => $household->country_code,
                'timezone' => $household->timezone,
            ] : null,
            'pluginState' => [
                'assets' => [
                    'enabled' => $household !== null
                        && app(PluginManager::class)->isEnabled(AssetsNetWorthPlugin::KEY),
                ],
                'backups' => [
                    'enabled' => $household !== null
                        && app(PluginManager::class)->isEnabled(BackupSnapshotPlugin::KEY),
                    'manage' => (bool) $membership?->isAdmin(),
                ],
            ],
            'newToken' => $request->session()->get('new_token'),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
