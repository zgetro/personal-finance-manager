<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Household;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AssetPortfolio
{
    public function __construct(protected CurrencyExchange $exchange) {}

    /**
     * @param  array{scope?: string|null, category?: string|null, status?: string|null, search?: string|null}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(Household $household, array $filters = []): Collection
    {
        $assets = $household->assets()
            ->with(['currentValuation', 'ownerships.user'])
            ->withCount([
                'valuations',
                'valuations as pending_valuations_count' => fn (Builder $query) => $query->where('status', 'pending'),
            ])
            ->when($filters['scope'] ?? null, fn (Builder $query, string $scope) => $query->where('scope', $scope))
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%")
                        ->orWhere('seller', 'like', "%{$search}%");
                });
            })
            ->orderByRaw('archived_at is not null')
            ->orderByDesc('created_at')
            ->get();

        return $assets->map(fn (Asset $asset) => $this->present($asset, $household->currency_code));
    }

    /**
     * @param  array{scope?: string|null, category?: string|null, status?: string|null, search?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function summary(Household $household, array $filters = []): array
    {
        return $this->summarise($this->rows($household, $filters));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function summarise(Collection $rows): array
    {
        $byCategory = $rows
            ->groupBy('category_label')
            ->map(fn (Collection $group, string $label) => [
                'label' => $label,
                'count' => $group->count(),
                'value_minor' => $group->sum('base_value_minor'),
            ])
            ->sortByDesc('value_minor')
            ->values();

        $byScope = $rows
            ->groupBy('scope_label')
            ->map(fn (Collection $group, string $label) => [
                'label' => $label,
                'count' => $group->count(),
                'value_minor' => $group->sum('base_value_minor'),
            ])
            ->sortByDesc('value_minor')
            ->values();

        return [
            'value_minor' => $rows->sum('base_value_minor'),
            'cost_minor' => $rows->sum('base_cost_minor'),
            'asset_count' => $rows->count(),
            'valued_count' => $rows->whereNotNull('value_minor')->count(),
            'unvalued_count' => $rows->whereNull('value_minor')->count(),
            'stale_count' => $rows->where('is_stale', true)->count(),
            'pending_count' => $rows->sum('pending_valuations_count'),
            'by_category' => $byCategory,
            'by_scope' => $byScope,
            'recent' => $rows->take(5)->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Asset $asset, string $baseCurrency): array
    {
        $valuation = $asset->currentValuation;
        $valueMinor = $valuation?->value_minor;
        $valuationCurrency = $valuation->currency_code ?? $asset->currency_code;

        $baseValue = $valueMinor !== null
            ? ($this->exchange->convert($valueMinor, $valuationCurrency, $baseCurrency) ?? $valueMinor)
            : 0;

        $costMinor = $asset->totalInitialCostMinor();
        $baseCost = $this->exchange->convert($costMinor, $asset->currency_code, $baseCurrency) ?? $costMinor;

        $owners = $asset->ownerships
            ->filter(fn ($ownership) => $ownership->isActive())
            ->map(fn ($ownership) => [
                'name' => $ownership->ownerName(),
                'percentage' => (float) $ownership->percentage,
            ])
            ->values();

        $staleAfter = (int) config('assets.stale_after_days', 365);
        $isStale = $valuation !== null
            && $valuation->effective_date->lt(now()->subDays($staleAfter));

        return [
            'id' => $asset->id,
            'name' => $asset->name,
            'category' => $asset->category,
            'category_label' => $asset->categoryLabel(),
            'subtype' => $asset->subtype,
            'subtype_label' => $asset->subtypeLabel(),
            'scope' => $asset->scope,
            'scope_label' => $asset->scopeLabel(),
            'status' => $asset->status,
            'status_label' => $asset->statusLabel(),
            'location' => $asset->location,
            'currency_code' => $asset->currency_code,
            'purchase_year' => $asset->purchase_year,
            'acquisition_date' => $asset->acquisition_date?->format('d M Y'),
            'purchase_price_minor' => $asset->purchase_price_minor,
            'acquisition_costs_minor' => $asset->acquisition_costs_minor,
            'total_cost_minor' => $costMinor,
            'base_cost_minor' => $baseCost,
            'value_minor' => $valueMinor,
            'base_value_minor' => $baseValue,
            'valuation_currency' => $valuationCurrency,
            'valuation_date' => $valuation?->effective_date?->format('d M Y'),
            'valuation_method' => $valuation?->method,
            'valuation_method_label' => $valuation?->methodLabel(),
            'valuation_source' => $valuation?->source,
            'valuation_status' => $valuation !== null ? 'approved' : 'missing',
            'is_stale' => $isStale,
            'valuations_count' => (int) ($asset->valuations_count ?? $asset->valuations->count()),
            'pending_valuations_count' => (int) ($asset->pending_valuations_count ?? 0),
            'owners' => $owners,
            'owners_label' => $owners->isEmpty()
                ? 'Unallocated'
                : $owners->map(fn (array $owner) => "{$owner['name']} {$owner['percentage']}%")->implode(', '),
            'archived_at' => $asset->archived_at?->format('d M Y'),
            'created_at' => $asset->created_at?->format('d M Y'),
        ];
    }
}
