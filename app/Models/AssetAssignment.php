<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $asset_id
 * @property string $role
 * @property int|null $user_id
 * @property string|null $assignee_name
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 */
#[Fillable([
    'asset_id', 'role', 'user_id', 'assignee_name', 'effective_from',
    'effective_to', 'notes',
])]
class AssetAssignment extends Model
{
    protected function casts(): array
    {
        return [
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

    public function assigneeName(): string
    {
        return $this->user->name ?? $this->assignee_name ?? 'Unassigned';
    }

    public function isActive(): bool
    {
        return $this->effective_to === null || $this->effective_to->isFuture();
    }
}
