<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Household, $this>
     */
    public function households(): BelongsToMany
    {
        return $this->belongsToMany(Household::class, 'household_members')
            ->withPivot(['role', 'can_view_all_finances', 'permissions', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<HouseholdMember, $this>
     */
    public function householdMembers(): HasMany
    {
        return $this->hasMany(HouseholdMember::class);
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class, 'member_id');
    }

    /**
     * Accounts this user can access as a primary or joint holder.
     *
     * @return BelongsToMany<Account, $this>
     */
    public function heldAccounts(): BelongsToMany
    {
        return $this->belongsToMany(Account::class, 'account_holders')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function household(): ?Household
    {
        if ($this->relationLoaded('households')) {
            return $this->households->first();
        }

        return $this->households()->first();
    }

    public function householdMember(Household $household): ?HouseholdMember
    {
        return $this->householdMembers()->where('household_id', $household->id)->first();
    }

    public function belongsToHousehold(Household $household): bool
    {
        return $this->householdMember($household) !== null;
    }

    public function canViewFinancesOf(User $member): bool
    {
        if ($this->id === $member->id) {
            return true;
        }

        $household = $this->household();

        if (! $household || ! $member->belongsToHousehold($household)) {
            return false;
        }

        $membership = $this->householdMember($household);

        return (bool) $membership?->can_view_all_finances;
    }
}
