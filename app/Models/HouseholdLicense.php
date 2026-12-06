<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $household_id
 * @property string $license_id
 * @property string $key_id
 * @property string $token
 * @property array<string, mixed> $payload
 * @property string $status
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable|null $not_before
 * @property CarbonImmutable|null $expires_at
 * @property int|null $activated_by
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $last_verified_at
 */
#[Fillable([
    'household_id', 'license_id', 'key_id', 'token', 'payload', 'status',
    'issued_at', 'not_before', 'expires_at', 'activated_by', 'activated_at',
    'last_verified_at',
])]
class HouseholdLicense extends Model
{
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'issued_at' => 'datetime',
            'not_before' => 'datetime',
            'expires_at' => 'datetime',
            'activated_at' => 'datetime',
            'last_verified_at' => 'datetime',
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
     * @return HasMany<LicenseEntitlement, $this>
     */
    public function entitlements(): HasMany
    {
        return $this->hasMany(LicenseEntitlement::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
