<?php

namespace App\Models;

use App\Enums\LicenseTerm;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $household_license_id
 * @property string $module_key
 * @property LicenseTerm $term
 * @property CarbonImmutable|null $expires_at
 * @property string $status
 * @property CarbonImmutable|null $last_verified_at
 */
#[Fillable([
    'household_license_id', 'module_key', 'term', 'expires_at', 'status',
    'last_verified_at',
])]
class LicenseEntitlement extends Model
{
    protected function casts(): array
    {
        return [
            'term' => LicenseTerm::class,
            'expires_at' => 'datetime',
            'last_verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<HouseholdLicense, $this>
     */
    public function license(): BelongsTo
    {
        return $this->belongsTo(HouseholdLicense::class, 'household_license_id');
    }

    public function isActiveAt(CarbonInterface $now): bool
    {
        if ($this->term === LicenseTerm::Perpetual) {
            return true;
        }

        return $this->expires_at !== null && $this->expires_at->greaterThan($now);
    }
}
