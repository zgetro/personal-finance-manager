<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $base_currency
 * @property string $quote_currency
 * @property string $rate
 * @property string $provider
 * @property Carbon $fetched_at
 */
#[Fillable(['base_currency', 'quote_currency', 'rate', 'provider', 'fetched_at'])]
class ExchangeRate extends Model
{
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:12',
            'fetched_at' => 'datetime',
        ];
    }
}
