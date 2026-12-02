<?php

namespace App\Models;

use App\Enums\ConsentDataClass;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $household_id
 * @property ConsentDataClass $data_class
 * @property bool $granted
 */
#[Fillable([
    'user_id', 'household_id', 'data_class', 'purpose', 'policy_version',
    'granted', 'granted_at', 'revoked_at', 'metadata',
])]
class Consent extends Model
{
    protected function casts(): array
    {
        return [
            'data_class' => ConsentDataClass::class,
            'granted' => 'boolean',
            'granted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
