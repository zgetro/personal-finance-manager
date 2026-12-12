<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetOwnership;
use App\Models\AssetValuation;
use App\Models\AuditLog;
use App\Models\Household;
use App\Services\AssetPortfolio;
use App\Services\CurrencyExchange;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AssetController extends Controller
{
    public function index(Request $request, AssetPortfolio $portfolio): Response
    {
        $household = $this->household($request);

        return Inertia::render('assets/index', [
            'summary' => $portfolio->summary($household),
            'categories' => $this->categoryOptions(),
            'baseCurrency' => $household->currency_code,
        ]);
    }

    public function all(Request $request, AssetPortfolio $portfolio): Response
    {
        $household = $this->household($request);

        $filters = [
            'scope' => $this->filterValue($request->query('scope'), $this->allowedKeys('assets.scopes')),
            'category' => $this->filterValue($request->query('category'), $this->allowedKeys('assets.categories')),
            'status' => $this->filterValue($request->query('status'), $this->allowedKeys('assets.statuses')),
            'search' => $request->query('search') ? (string) $request->query('search') : null,
        ];

        $rows = $portfolio->rows($household, $filters);

        return Inertia::render('assets/all', [
            'assets' => $rows,
            'summary' => $portfolio->summarise($rows),
            'filters' => $filters,
            'categories' => $this->categoryOptions(),
            'scopes' => $this->optionList(config('assets.scopes')),
            'statuses' => $this->optionList(config('assets.statuses')),
            'baseCurrency' => $household->currency_code,
        ]);
    }

    public function create(Request $request, CurrencyExchange $exchange): Response
    {
        $household = $this->household($request);

        return Inertia::render('assets/create', [
            'categories' => $this->categoryOptions(),
            'scopes' => $this->optionList(config('assets.scopes')),
            'statuses' => $this->optionList(config('assets.statuses')),
            'valuationMethods' => $this->optionList(config('assets.valuation_methods')),
            'members' => $this->memberOptions($request, $household),
            'currencies' => $exchange->availableCurrencies($household->currency_code),
            'baseCurrency' => $household->currency_code,
            'isAdmin' => $this->membership($request)->isAdmin(),
        ]);
    }

    public function store(Request $request, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);
        $membership = $this->membership($request);

        $validated = $this->validateAsset($request, $household, $exchange);

        $asset = DB::transaction(function () use ($request, $household, $membership, $validated) {
            $asset = Asset::create([
                'household_id' => $household->id,
                'created_by' => $request->user()->id,
                'name' => $validated['name'],
                'category' => $validated['category'],
                'subtype' => $validated['subtype'] ?? null,
                'scope' => $validated['scope'],
                'status' => $validated['status'] ?? 'active',
                'description' => $validated['description'] ?? null,
                'acquisition_date' => $validated['acquisition_date'] ?? null,
                'purchase_year' => $validated['purchase_year'] ?? null,
                'seller' => $validated['seller'] ?? null,
                'purchase_price_minor' => Money::toMinor($validated['purchase_price'] ?? 0, $validated['currency_code']),
                'acquisition_costs_minor' => Money::toMinor($validated['acquisition_costs'] ?? 0, $validated['currency_code']),
                'currency_code' => strtoupper($validated['currency_code']),
                'location' => $validated['location'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            if (filled($validated['initial_value'] ?? null)) {
                $approved = $membership->isAdmin();

                AssetValuation::create([
                    'asset_id' => $asset->id,
                    'value_minor' => Money::toMinor($validated['initial_value'], $validated['currency_code']),
                    'currency_code' => strtoupper($validated['currency_code']),
                    'effective_date' => $validated['valuation_date'] ?? now()->toDateString(),
                    'method' => $validated['valuation_method'] ?? 'manual_market_estimate',
                    'source' => $validated['valuation_source'] ?? null,
                    'status' => $approved ? AssetValuation::STATUS_APPROVED : AssetValuation::STATUS_PENDING,
                    'submitted_by' => $request->user()->id,
                    'reviewed_by' => $approved ? $request->user()->id : null,
                    'reviewed_at' => $approved ? now() : null,
                ]);
            }

            $ownerId = $validated['owner_user_id'] ?? $request->user()->id;

            AssetOwnership::create([
                'asset_id' => $asset->id,
                'owner_type' => 'member',
                'user_id' => $ownerId,
                'percentage' => (float) ($validated['ownership_percentage'] ?? 100),
                'basis' => 'legal',
                'effective_from' => now()->toDateString(),
            ]);

            return $asset;
        });

        $this->audit($request, 'asset.created', $asset, [], [
            'name' => $asset->name,
            'category' => $asset->category,
            'scope' => $asset->scope,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Asset added to your register.',
        ]);

        return redirect()->route('assets.show', $asset);
    }

    public function show(Request $request, Asset $asset, AssetPortfolio $portfolio, CurrencyExchange $exchange): Response
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);

        $asset->load([
            'currentValuation',
            'valuations.submittedBy',
            'valuations.reviewedBy',
            'ownerships.user',
            'assignments.user',
            'creator',
        ]);

        $activity = AuditLog::query()
            ->with('user')
            ->where('household_id', $household->id)
            ->where('auditable_type', $asset->getMorphClass())
            ->where('auditable_id', $asset->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->user->name ?? 'System',
                'at' => $log->created_at?->format('d M Y, H:i'),
                'changes' => $log->new_values,
            ]);

        return Inertia::render('assets/show', [
            'asset' => $portfolio->present($asset, $household->currency_code),
            'details' => [
                'description' => $asset->description,
                'seller' => $asset->seller,
                'notes' => $asset->notes,
                'purchase_year' => $asset->purchase_year,
                'acquisition_date' => $asset->acquisition_date?->format('Y-m-d'),
                'created_by' => $asset->creator?->name,
                'created_at' => $asset->created_at?->format('d M Y'),
            ],
            'valuations' => $asset->valuations->map(fn (AssetValuation $valuation) => [
                'id' => $valuation->id,
                'value_minor' => $valuation->value_minor,
                'currency_code' => $valuation->currency_code,
                'effective_date' => $valuation->effective_date->format('d M Y'),
                'method' => $valuation->method,
                'method_label' => $valuation->methodLabel(),
                'source' => $valuation->source,
                'confidence' => $valuation->confidence,
                'status' => $valuation->status,
                'notes' => $valuation->notes,
                'submitted_by' => $valuation->submittedBy?->name,
                'reviewed_by' => $valuation->reviewedBy?->name,
                'reviewed_at' => $valuation->reviewed_at?->format('d M Y, H:i'),
                'is_current' => $asset->currentValuation?->id === $valuation->id,
            ]),
            'ownerships' => $asset->ownerships->map(fn (AssetOwnership $ownership) => [
                'id' => $ownership->id,
                'owner_type' => $ownership->owner_type,
                'owner' => $ownership->ownerName(),
                'percentage' => (float) $ownership->percentage,
                'basis' => $ownership->basis,
                'effective_from' => $ownership->effective_from->format('d M Y'),
                'effective_to' => $ownership->effective_to?->format('d M Y'),
                'is_active' => $ownership->isActive(),
            ]),
            'assignments' => $asset->assignments->map(fn ($assignment) => [
                'id' => $assignment->id,
                'role' => $assignment->role,
                'assignee' => $assignment->assigneeName(),
                'effective_from' => $assignment->effective_from->format('d M Y'),
                'effective_to' => $assignment->effective_to?->format('d M Y'),
                'notes' => $assignment->notes,
                'is_active' => $assignment->isActive(),
            ]),
            'activity' => $activity,
            'members' => $this->memberOptions($request, $household),
            'valuationsConfig' => [
                'methods' => $this->optionList(config('assets.valuation_methods')),
                'statuses' => [
                    AssetValuation::STATUS_DRAFT,
                    AssetValuation::STATUS_PENDING,
                    AssetValuation::STATUS_APPROVED,
                    AssetValuation::STATUS_REJECTED,
                    AssetValuation::STATUS_SUPERSEDED,
                ],
            ],
            'ownershipSummary' => [
                'allocated' => (float) $asset->ownerships
                    ->filter(fn (AssetOwnership $ownership) => $ownership->isActive())
                    ->sum(fn (AssetOwnership $ownership) => (float) $ownership->percentage),
            ],
            'categories' => $this->categoryOptions(),
            'scopes' => $this->optionList((array) config('assets.scopes')),
            'statuses' => $this->optionList((array) config('assets.statuses')),
            'currencies' => $exchange->availableCurrencies($household->currency_code),
            'isAdmin' => $this->membership($request)->isAdmin(),
            'baseCurrency' => $household->currency_code,
        ]);
    }

    public function update(Request $request, Asset $asset, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);

        $validated = $this->validateAsset($request, $household, $exchange, updating: true);

        $old = [
            'name' => $asset->name,
            'category' => $asset->category,
            'scope' => $asset->scope,
            'status' => $asset->status,
        ];

        $asset->update([
            'name' => $validated['name'],
            'category' => $validated['category'],
            'subtype' => $validated['subtype'] ?? null,
            'scope' => $validated['scope'],
            'status' => $validated['status'] ?? $asset->status,
            'description' => $validated['description'] ?? null,
            'acquisition_date' => $validated['acquisition_date'] ?? null,
            'purchase_year' => $validated['purchase_year'] ?? null,
            'seller' => $validated['seller'] ?? null,
            'purchase_price_minor' => Money::toMinor($validated['purchase_price'] ?? 0, $validated['currency_code']),
            'acquisition_costs_minor' => Money::toMinor($validated['acquisition_costs'] ?? 0, $validated['currency_code']),
            'currency_code' => strtoupper($validated['currency_code']),
            'location' => $validated['location'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit($request, 'asset.updated', $asset, $old, [
            'name' => $asset->name,
            'category' => $asset->category,
            'scope' => $asset->scope,
            'status' => $asset->status,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Asset updated.']);

        return back();
    }

    public function archive(Request $request, Asset $asset): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($asset->household_id === $household->id, 404);

        $asset->update([
            'status' => 'archived',
            'archived_at' => now(),
        ]);

        $this->audit($request, 'asset.archived', $asset, [], ['name' => $asset->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Asset archived. History is preserved.']);

        return redirect()->route('assets.all');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateAsset(Request $request, Household $household, CurrencyExchange $exchange, bool $updating = false): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in($this->allowedKeys('assets.categories'))],
            'subtype' => ['nullable', 'string', 'max:80'],
            'scope' => ['required', Rule::in($this->allowedKeys('assets.scopes'))],
            'status' => ['nullable', Rule::in($this->allowedKeys('assets.statuses'))],
            'description' => ['nullable', 'string', 'max:2000'],
            'acquisition_date' => ['nullable', 'date'],
            'purchase_year' => ['nullable', 'integer', 'min:1900', 'max:'.(now()->year + 1)],
            'seller' => ['nullable', 'string', 'max:160'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'acquisition_costs' => ['nullable', 'numeric', 'min:0'],
            'currency_code' => ['required', 'string', 'size:3', Rule::in($exchange->availableCurrencies($household->currency_code))],
            'location' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'initial_value' => $updating ? ['prohibited'] : ['nullable', 'numeric', 'min:0'],
            'valuation_date' => ['nullable', 'date'],
            'valuation_method' => ['nullable', Rule::in($this->allowedKeys('assets.valuation_methods'))],
            'valuation_source' => ['nullable', 'string', 'max:160'],
            'owner_user_id' => ['nullable', 'integer', Rule::exists('household_members', 'user_id')->where('household_id', $household->id)],
            'ownership_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function categoryOptions(): array
    {
        return collect((array) config('assets.categories'))
            ->map(fn (array $category, string $key) => [
                'value' => $key,
                'label' => $category['label'],
                'subtypes' => $this->optionList((array) ($category['subtypes'] ?? [])),
                'valuation_methods' => array_values((array) ($category['valuation_methods'] ?? [])),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, string>  $options
     * @return array<int, array{value: string, label: string}>
     */
    protected function optionList(array $options): array
    {
        $result = [];

        foreach ($options as $value => $label) {
            $result[] = [
                'value' => (string) $value,
                'label' => (string) $label,
            ];
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    protected function allowedKeys(string $configKey): array
    {
        return array_map('strval', array_keys((array) config($configKey, [])));
    }

    /**
     * @param  array<int, string>  $allowed
     */
    protected function filterValue(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }
}
