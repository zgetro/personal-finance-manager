<?php

namespace App\Models;

use App\Enums\AssetType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $household_id
 * @property int $member_id
 * @property string $name
 * @property string|null $symbol
 * @property AssetType $asset_type
 * @property string $currency_code
 * @property string $quantity
 * @property int $avg_cost_minor
 * @property int $current_value_minor
 */
#[Fillable([
    'household_id', 'member_id', 'account_id', 'name', 'symbol', 'asset_type',
    'currency_code', 'quantity', 'avg_cost_minor', 'current_value_minor',
    'valuation_source', 'valued_at',
])]
class InvestmentAsset extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'asset_type' => AssetType::class,
            'quantity' => 'decimal:8',
            'avg_cost_minor' => 'integer',
            'current_value_minor' => 'integer',
            'valued_at' => 'datetime',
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
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return HasMany<InvestmentValuation, $this>
     */
    public function valuations(): HasMany
    {
        return $this->hasMany(InvestmentValuation::class);
    }

    /**
     * @return HasOne<DepositDetail, $this>
     */
    public function depositDetail(): HasOne
    {
        return $this->hasOne(DepositDetail::class);
    }

    public function gainLossMinor(): int
    {
        return $this->current_value_minor - $this->avg_cost_minor;
    }

    public function gainLossPercent(): float
    {
        if ($this->avg_cost_minor <= 0) {
            return 0.0;
        }

        return round($this->gainLossMinor() / $this->avg_cost_minor * 100, 2);
    }
}
