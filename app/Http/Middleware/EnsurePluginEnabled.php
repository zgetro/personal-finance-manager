<?php

namespace App\Http\Middleware;

use App\Plugins\PluginManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePluginEnabled
{
    public function __construct(protected PluginManager $plugins) {}

    public function handle(Request $request, Closure $next, string $pluginKey): Response
    {
        abort_unless($this->plugins->isEnabled($pluginKey), 404);

        return $next($request);
    }
}
