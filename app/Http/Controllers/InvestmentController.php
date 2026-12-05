<?php

namespace App\Http\Controllers;

use App\Enums\AssetType;
use App\Models\InvestmentAsset;
use App\Models\InvestmentValuation;
use App\Services\CurrencyExchange;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InvestmentController extends Controller
{
    public function index(Request $request, CurrencyExchange $exchange): Response
    {
        $household = $this->household($request);

        $assets = $household->investmentAssets()
            ->with(['account', 'member'])
            ->orderBy('asset_type')
            ->orderBy('name')
            ->get();

        $mapped = $assets->map(function (InvestmentAsset $asset) use ($household, $exchange) {
            $gainLoss = $asset->gainLossMinor();

            return [
                'id' => $asset->id,
                'name' => $asset->name,
                'symbol' => $asset->symbol,
                'asset_type' => $asset->asset_type->value,
                'asset_type_label' => $asset->asset_type->label(),
                'currency_code' => $asset->currency_code,
                'quantity' => (float) $asset->quantity,
                'avg_cost_minor' => $asset->avg_cost_minor,
                'current_value_minor' => $asset->current_value_minor,
                'gain_loss_minor' => $gainLoss,
                'base_avg_cost_minor' => $exchange->convert($asset->avg_cost_minor, $asset->currency_code, $household->currency_code) ?? $asset->avg_cost_minor,
                'base_current_value_minor' => $exchange->convert($asset->current_value_minor, $asset->currency_code, $household->currency_code) ?? $asset->current_value_minor,
                'base_gain_loss_minor' => $exchange->convert($gainLoss, $asset->currency_code, $household->currency_code) ?? $gainLoss,
                'gain_loss_percent' => $asset->gainLossPercent(),
                'valuation_source' => $asset->valuation_source,
                'valued_at' => $asset->valued_at?->format('d M Y'),
                'account' => $asset->account?->name,
                'member' => $asset->member->name,
            ];
        });

        $byType = $mapped->groupBy('asset_type_label')->map(fn ($group, $label) => [
            'label' => $label,
            'value_minor' => $group->sum('base_current_value_minor'),
        ])->values();

        return Inertia::render('investments/index', [
            'assets' => $mapped,
            'byType' => $byType,
            'totals' => [
                'value_minor' => $mapped->sum('base_current_value_minor'),
                'cost_minor' => $mapped->sum('base_avg_cost_minor'),
                'gain_loss_minor' => $mapped->sum('base_gain_loss_minor'),
                'count' => $mapped->count(),
            ],
            'assetTypes' => AssetType::options(),
            'accounts' => $this->visibleAccounts($request->user(), $household)->active()->orderBy('name')->get(['id', 'name', 'currency_code']),
            'members' => $this->memberOptions($request, $household),
            'currencies' => $exchange->availableCurrencies($household->currency_code),
            'baseCurrency' => $household->currency_code,
        ]);
    }

    public function store(Request $request, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'symbol' => ['nullable', 'string', 'max:30'],
            'asset_type' => ['required', Rule::enum(AssetType::class)],
            'currency_code' => ['required', 'string', 'size:3', Rule::in($exchange->availableCurrencies($household->currency_code))],
            'quantity' => ['required', 'numeric', 'min:0'],
            'avg_cost' => ['required', 'numeric', 'min:0'],
            'current_value' => ['required', 'numeric', 'min:0'],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('household_id', $household->id)],
            'member_id' => ['nullable', 'integer', Rule::exists('household_members', 'user_id')->where('household_id', $household->id)],
        ]);

        $asset = InvestmentAsset::create([
            'household_id' => $household->id,
            'member_id' => $validated['member_id'] ?? $request->user()->id,
            'account_id' => $validated['account_id'] ?? null,
            'name' => $validated['name'],
            'symbol' => $validated['symbol'] ?? null,
            'asset_type' => $validated['asset_type'],
            'currency_code' => strtoupper($validated['currency_code']),
            'quantity' => $validated['quantity'],
            'avg_cost_minor' => Money::toMinor($validated['avg_cost'], $validated['currency_code']),
            'current_value_minor' => Money::toMinor($validated['current_value'], $validated['currency_code']),
            'valuation_source' => 'manual',
            'valued_at' => now(),
        ]);

        InvestmentValuation::create([
            'investment_asset_id' => $asset->id,
            'value_minor' => $asset->current_value_minor,
            'valued_on' => now()->toDateString(),
            'source' => 'manual',
        ]);

        $this->audit($request, 'investment.created', $asset, [], ['name' => $asset->name, 'value_minor' => $asset->current_value_minor]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Holding added.']);

        return back();
    }

    public function storeValuation(Request $request, InvestmentAsset $asset): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);

        $validated = $request->validate([
            'value' => ['required', 'numeric', 'min:0'],
            'valued_on' => ['required', 'date'],
            'source' => ['nullable', 'string', 'max:80'],
        ]);

        $oldValue = $asset->current_value_minor;
        $valueMinor = Money::toMinor($validated['value'], $asset->currency_code);

        InvestmentValuation::create([
            'investment_asset_id' => $asset->id,
            'value_minor' => $valueMinor,
            'valued_on' => $validated['valued_on'],
            'source' => $validated['source'] ?? 'manual',
        ]);

        $asset->update([
            'current_value_minor' => $valueMinor,
            'valuation_source' => $validated['source'] ?? 'manual',
            'valued_at' => now(),
        ]);

        $this->audit($request, 'investment.valued', $asset, ['current_value_minor' => $oldValue], ['current_value_minor' => $valueMinor]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Valuation recorded with source and date.']);

        return back();
    }

    public function destroy(Request $request, InvestmentAsset $asset): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);

        $this->audit($request, 'investment.deleted', $asset, ['name' => $asset->name]);
        $asset->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Holding removed.']);

        return back();
    }
}
