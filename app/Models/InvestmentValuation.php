<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $investment_asset_id
 * @property int $value_minor
 * @property Carbon $valued_on
 */
#[Fillable(['investment_asset_id', 'value_minor', 'valued_on', 'source'])]
class InvestmentValuation extends Model
{
    protected function casts(): array
    {
        return [
            'value_minor' => 'integer',
            'valued_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<InvestmentAsset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(InvestmentAsset::class, 'investment_asset_id');
    }
}
