<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $investment_asset_id
 * @property string $deposit_kind
 * @property int $principal_minor
 * @property int $interest_rate_bps
 * @property string|null $compounding
 * @property Carbon|null $start_date
 * @property Carbon|null $maturity_date
 * @property string $payout_frequency
 * @property int|null $installment_minor
 */
#[Fillable([
    'investment_asset_id', 'deposit_kind', 'principal_minor', 'interest_rate_bps',
    'compounding', 'start_date', 'maturity_date', 'payout_frequency', 'installment_minor',
])]
class DepositDetail extends Model
{
    protected function casts(): array
    {
        return [
            'principal_minor' => 'integer',
            'interest_rate_bps' => 'integer',
            'start_date' => 'date',
            'maturity_date' => 'date',
            'installment_minor' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<InvestmentAsset, $this>
     */
    public function investmentAsset(): BelongsTo
    {
        return $this->belongsTo(InvestmentAsset::class);
    }
}
