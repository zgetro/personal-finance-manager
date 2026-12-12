<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $household_id
 * @property string $name
 * @property string $category
 * @property string|null $subtype
 * @property string $scope
 * @property string $status
 * @property string $currency_code
 * @property int $purchase_price_minor
 * @property int $acquisition_costs_minor
 * @property Carbon|null $acquisition_date
 * @property Carbon|null $archived_at
 * @property-read AssetValuation|null $currentValuation
 * @property-read Collection<int, AssetValuation> $valuations
 * @property-read Collection<int, AssetOwnership> $ownerships
 * @property-read Collection<int, AssetAssignment> $assignments
 */
#[Fillable([
    'household_id', 'created_by', 'name', 'category', 'subtype', 'scope',
    'status', 'description', 'acquisition_date', 'purchase_year', 'seller',
    'purchase_price_minor', 'acquisition_costs_minor', 'currency_code',
    'location', 'notes', 'archived_at',
])]
class Asset extends Model
{
    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date',
            'archived_at' => 'datetime',
            'purchase_price_minor' => 'integer',
            'acquisition_costs_minor' => 'integer',
            'purchase_year' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<AssetValuation, $this>
     */
    public function valuations(): HasMany
    {
        return $this->hasMany(AssetValuation::class)->orderByDesc('effective_date')->orderByDesc('id');
    }

    /**
     * The latest approved valuation. Draft and pending values never affect net worth.
     *
     * @return HasOne<AssetValuation, $this>
     */
    public function currentValuation(): HasOne
    {
        return $this->hasOne(AssetValuation::class)
            ->ofMany(
                ['effective_date' => 'max', 'id' => 'max'],
                fn (Builder $query) => $query->where('status', AssetValuation::STATUS_APPROVED),
            )
            ->where('status', AssetValuation::STATUS_APPROVED);
    }

    /**
     * @return HasMany<AssetOwnership, $this>
     */
    public function ownerships(): HasMany
    {
        return $this->hasMany(AssetOwnership::class)->orderBy('effective_from');
    }

    /**
     * @return HasMany<AssetAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class)->orderBy('effective_from');
    }

    public function totalInitialCostMinor(): int
    {
        return $this->purchase_price_minor + $this->acquisition_costs_minor;
    }

    public function currentValueMinor(): ?int
    {
        return $this->currentValuation?->value_minor;
    }

    public function categoryLabel(): string
    {
        return (string) config("assets.categories.{$this->category}.label", ucfirst(str_replace('_', ' ', $this->category)));
    }

    public function subtypeLabel(): ?string
    {
        if ($this->subtype === null) {
            return null;
        }

        return config("assets.categories.{$this->category}.subtypes.{$this->subtype}")
            ?? ucfirst(str_replace('_', ' ', $this->subtype));
    }

    public function scopeLabel(): string
    {
        return (string) config("assets.scopes.{$this->scope}", ucfirst($this->scope));
    }

    public function statusLabel(): string
    {
        return (string) config("assets.statuses.{$this->status}", ucfirst(str_replace('_', ' ', $this->status)));
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null || $this->status === 'archived';
    }
}
