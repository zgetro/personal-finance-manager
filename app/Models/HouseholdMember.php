<?php

namespace App\Models;

use App\Enums\HouseholdRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $household_id
 * @property int $user_id
 * @property HouseholdRole $role
 * @property string|null $currency_code
 * @property bool $can_view_all_finances
 * @property array<string, mixed>|null $permissions
 */
#[Fillable(['household_id', 'user_id', 'role', 'currency_code', 'can_view_all_finances', 'permissions', 'joined_at'])]
class HouseholdMember extends Model
{
    protected function casts(): array
    {
        return [
            'role' => HouseholdRole::class,
            'can_view_all_finances' => 'boolean',
            'permissions' => 'array',
            'joined_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAdmin(): bool
    {
        return $this->role->canManageHousehold();
    }

    public function canManageAiIntegrations(): bool
    {
        return $this->isAdmin();
    }

    public function canViewAiUsage(): bool
    {
        return $this->isAdmin() || (bool) ($this->permissions['ai_view_usage'] ?? false);
    }

    public function canReviewAiRules(): bool
    {
        return $this->isAdmin() || (bool) ($this->permissions['ai_review_rules'] ?? false);
    }

    public function resolvedCurrency(): string
    {
        return $this->currency_code ?? $this->household->currency_code;
    }
}
