<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ApiTokenController extends Controller
{
    public function index(Request $request): Response
    {
        $household = $this->household($request);

        $tokens = ApiToken::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ApiToken $token) => [
                'id' => $token->id,
                'name' => $token->name,
                'abilities' => $token->abilities,
                'last_used_at' => $token->last_used_at?->format('d M Y, H:i'),
                'expires_at' => $token->expires_at?->format('d M Y'),
                'revoked_at' => $token->revoked_at?->format('d M Y, H:i'),
                'is_active' => $token->isActive(),
                'created_at' => $token->created_at->format('d M Y'),
            ]);

        return Inertia::render('settings/api-tokens', [
            'tokens' => $tokens,
            'abilities' => [
                ['value' => 'read', 'label' => 'Read accounts, transactions and reports'],
                ['value' => 'write', 'label' => 'Write (reserved for future mobile sync)'],
            ],
            'householdCurrency' => $household->currency_code,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $household = $this->household($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', Rule::in(['read', 'write'])],
        ]);

        $plain = 'pfm_'.Str::random(48);

        $token = ApiToken::create([
            'user_id' => $request->user()->id,
            'household_id' => $household->id,
            'name' => $validated['name'],
            'token_hash' => hash('sha256', $plain),
            'abilities' => array_values(array_unique($validated['abilities'])),
        ]);

        $this->audit($request, 'api_token.created', $token, [], ['name' => $token->name, 'abilities' => $token->abilities]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'API token created. Copy it now, it will not be shown again.']);

        return back()->with('new_token', $plain);
    }

    public function destroy(Request $request, ApiToken $token): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($token->user_id === $request->user()->id && $token->household_id === $household->id, 404);

        $token->update(['revoked_at' => now()]);
        $this->audit($request, 'api_token.revoked', $token, ['name' => $token->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Token revoked. Requests using it will now fail.']);

        return back();
    }
}
