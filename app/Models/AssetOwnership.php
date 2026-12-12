<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $asset_id
 * @property string $owner_type
 * @property int|null $user_id
 * @property string|null $owner_label
 * @property string $percentage
 * @property string $basis
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 */
#[Fillable([
    'asset_id', 'owner_type', 'user_id', 'owner_label', 'percentage', 'basis',
    'effective_from', 'effective_to',
])]
class AssetOwnership extends Model
{
    protected function casts(): array
    {
        return [
            'percentage' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ownerName(): string
    {
        return $this->user->name ?? $this->owner_label ?? 'Unallocated';
    }

    public function isActive(): bool
    {
        return $this->effective_to === null || $this->effective_to->isFuture();
    }
}
