<?php

namespace App\Services;

use App\Enums\HouseholdRole;
use App\Models\AuditLog;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class HouseholdProvisioner
{
    /**
     * @param  array{name: string, country_code: string, currency_code: string, timezone: string, financial_year_start_month: int}  $data
     */
    public function create(User $owner, array $data): Household
    {
        return DB::transaction(function () use ($owner, $data) {
            $household = Household::create($data);

            HouseholdMember::create([
                'household_id' => $household->id,
                'user_id' => $owner->id,
                'role' => HouseholdRole::Owner,
                'currency_code' => $household->currency_code,
                'can_view_all_finances' => true,
                'joined_at' => now(),
            ]);

            DefaultCategories::seedFor($household);

            AuditLog::record($household, $owner, 'household.created', $household, [], [
                'name' => $household->name,
                'currency_code' => $household->currency_code,
            ]);

            return $household;
        });
    }
}
