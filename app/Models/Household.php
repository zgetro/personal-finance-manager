<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $name
 * @property string $country_code
 * @property string $currency_code
 * @property string $timezone
 * @property int $financial_year_start_month
 */
#[Fillable(['name', 'country_code', 'currency_code', 'timezone', 'financial_year_start_month'])]
class Household extends Model
{
    use HasFactory;

    /**
     * @return HasMany<HouseholdMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(HouseholdMember::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'household_members')
            ->withPivot(['role', 'can_view_all_finances', 'permissions', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<HouseholdInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(HouseholdInvitation::class);
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * @return HasMany<ImportBatch, $this>
     */
    public function importBatches(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }

    /**
     * @return HasMany<Budget, $this>
     */
    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    /**
     * @return HasMany<CategorizationRule, $this>
     */
    public function categorizationRules(): HasMany
    {
        return $this->hasMany(CategorizationRule::class);
    }

    /**
     * @return HasMany<Goal, $this>
     */
    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    /**
     * @return HasMany<InvestmentAsset, $this>
     */
    public function investmentAssets(): HasMany
    {
        return $this->hasMany(InvestmentAsset::class);
    }

    /**
     * @return HasMany<Asset, $this>
     */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /**
     * @return HasOne<HouseholdLicense, $this>
     */
    public function license(): HasOne
    {
        return $this->hasOne(HouseholdLicense::class);
    }

    /**
     * @return HasMany<Snapshot, $this>
     */
    public function snapshots(): HasMany
    {
        return $this->hasMany(Snapshot::class);
    }

    /**
     * @return HasOne<SnapshotSchedule, $this>
     */
    public function snapshotSchedule(): HasOne
    {
        return $this->hasOne(SnapshotSchedule::class);
    }

    /**
     * @return HasMany<SnapshotRestore, $this>
     */
    public function snapshotRestores(): HasMany
    {
        return $this->hasMany(SnapshotRestore::class);
    }

    /**
     * @return HasMany<AiConnection, $this>
     */
    public function aiConnections(): HasMany
    {
        return $this->hasMany(AiConnection::class);
    }

    /**
     * @return HasMany<AiTaskRoute, $this>
     */
    public function aiTaskRoutes(): HasMany
    {
        return $this->hasMany(AiTaskRoute::class);
    }

    /**
     * @return HasMany<AiTaskPolicy, $this>
     */
    public function aiTaskPolicies(): HasMany
    {
        return $this->hasMany(AiTaskPolicy::class);
    }

    /**
     * @return HasMany<AiRequest, $this>
     */
    public function aiRequests(): HasMany
    {
        return $this->hasMany(AiRequest::class);
    }

    /**
     * @return HasMany<AiRuleCandidate, $this>
     */
    public function aiRuleCandidates(): HasMany
    {
        return $this->hasMany(AiRuleCandidate::class);
    }

    /**
     * @return HasMany<AiRule, $this>
     */
    public function aiRules(): HasMany
    {
        return $this->hasMany(AiRule::class);
    }

    /**
     * @return HasMany<AiAuditLog, $this>
     */
    public function aiAuditLogs(): HasMany
    {
        return $this->hasMany(AiAuditLog::class);
    }

    public function hasAiProviderConfigured(): bool
    {
        return $this->aiConnections()
            ->where('is_enabled', true)
            ->whereNull('unlinked_at')
            ->whereIn('status', ['connected', 'not_tested'])
            ->exists();
    }

    public function memberFor(User $user): ?HouseholdMember
    {
        return $this->members()->where('user_id', $user->id)->first();
    }
}
