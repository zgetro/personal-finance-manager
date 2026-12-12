<?php

namespace App\Services\Snapshots;

use App\Models\Household;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Defines which household tables travel in a snapshot, in dependency order.
 *
 * The exporter writes parents before children. A restore deletes children
 * before parents and inserts parents before children. Tables that hold
 * security or legal history (users, tokens, audit logs, consents, licences)
 * are deliberately excluded.
 */
class SnapshotSchema
{
    /**
     * Tables included in the archive, parents first.
     *
     * @var list<string>
     */
    public const EXPORT_TABLES = [
        'households',
        'household_members',
        'accounts',
        'account_holders',
        'categories',
        'categorization_rules',
        'import_batches',
        'transactions',
        'transaction_splits',
        'budgets',
        'goals',
        'goal_contributions',
        'investment_assets',
        'investment_valuations',
        'deposit_details',
        'assets',
        'asset_valuations',
        'asset_ownerships',
        'asset_assignments',
    ];

    /**
     * Tables replaced during a restore, parents first.
     *
     * @var list<string>
     */
    public const RESTORE_TABLES = [
        'accounts',
        'account_holders',
        'categories',
        'categorization_rules',
        'import_batches',
        'transactions',
        'transaction_splits',
        'budgets',
        'goals',
        'goal_contributions',
        'investment_assets',
        'investment_valuations',
        'deposit_details',
        'assets',
        'asset_valuations',
        'asset_ownerships',
        'asset_assignments',
    ];

    /**
     * Deletion order for a restore, children first. Raw import staging rows
     * are not snapshotted, so they are cleared to keep imports consistent.
     *
     * @var list<string>
     */
    public const DELETE_ORDER = [
        'asset_assignments',
        'asset_ownerships',
        'asset_valuations',
        'assets',
        'deposit_details',
        'investment_valuations',
        'investment_assets',
        'goal_contributions',
        'goals',
        'budgets',
        'transaction_splits',
        'raw_import_rows',
        'transactions',
        'import_batches',
        'categorization_rules',
        'categories',
        'account_holders',
        'accounts',
    ];

    /**
     * Tables kept in the archive for reference but never written back.
     *
     * @var list<string>
     */
    public const NOT_RESTORED = [
        'household_members',
    ];

    /**
     * Data deliberately outside the snapshot scope.
     *
     * @var list<string>
     */
    public const EXCLUDED = [
        'users, passwords, 2FA and passkeys',
        'sessions and password-reset tokens',
        'API tokens',
        'audit logs and consent records',
        'licences and installation identity',
        'plugin switches and third-party dependencies',
        'AI connections, rules, requests and usage logs',
        'currency exchange-rate cache',
        'raw statement-import staging rows',
        'queues, cache and failed jobs',
    ];

    /**
     * Columns that point at a category/transaction which may not exist yet
     * when the row is inserted. They are nulled and patched afterwards.
     *
     * @var array<string, list<string>>
     */
    public const DEFERRED_COLUMNS = [
        'categories' => ['parent_id'],
        'transactions' => ['related_transaction_id'],
    ];

    /**
     * User references that need validation or remapping on restore.
     *
     * @var array<string, list<string>>
     */
    public const USER_COLUMNS = [
        'accounts' => ['member_id'],
        'account_holders' => ['user_id'],
        'categorization_rules' => ['member_id'],
        'import_batches' => ['user_id'],
        'transactions' => ['member_id', 'created_by', 'verified_by'],
        'budgets' => ['member_id'],
        'goals' => ['member_id'],
        'goal_contributions' => ['user_id'],
        'investment_assets' => ['member_id'],
        'assets' => ['created_by'],
        'asset_valuations' => ['submitted_by', 'reviewed_by'],
        'asset_ownerships' => ['user_id'],
        'asset_assignments' => ['user_id'],
    ];

    /**
     * User references that cannot be null. Missing users are replaced by the
     * restoring administrator, and the substitution is reported.
     *
     * @var array<string, list<string>>
     */
    public const REQUIRED_USER_COLUMNS = [
        'accounts' => ['member_id'],
        'account_holders' => ['user_id'],
        'import_batches' => ['user_id'],
        'transactions' => ['member_id'],
        'investment_assets' => ['member_id'],
    ];

    public static function exportQuery(string $table, Household $household): Builder
    {
        $householdId = $household->id;

        return match ($table) {
            'households' => DB::table('households')->where('id', $householdId),
            'household_members' => DB::table('household_members')->where('household_id', $householdId),
            'account_holders' => DB::table('account_holders')
                ->whereIn('account_id', self::householdIds('accounts', $householdId)),
            'transaction_splits' => DB::table('transaction_splits')
                ->whereIn('transaction_id', self::householdIds('transactions', $householdId)),
            'goal_contributions' => DB::table('goal_contributions')
                ->whereIn('goal_id', self::householdIds('goals', $householdId)),
            'investment_valuations' => DB::table('investment_valuations')
                ->whereIn('investment_asset_id', self::householdIds('investment_assets', $householdId)),
            'deposit_details' => DB::table('deposit_details')
                ->whereIn('investment_asset_id', self::householdIds('investment_assets', $householdId)),
            'asset_valuations' => DB::table('asset_valuations')
                ->whereIn('asset_id', self::householdIds('assets', $householdId)),
            'asset_ownerships' => DB::table('asset_ownerships')
                ->whereIn('asset_id', self::householdIds('assets', $householdId)),
            'asset_assignments' => DB::table('asset_assignments')
                ->whereIn('asset_id', self::householdIds('assets', $householdId)),
            default => DB::table($table)->where('household_id', $householdId),
        };
    }

    public static function deleteQuery(string $table, Household $household): Builder
    {
        $householdId = $household->id;

        return match ($table) {
            'asset_assignments' => DB::table('asset_assignments')
                ->whereIn('asset_id', self::householdIds('assets', $householdId)),
            'asset_ownerships' => DB::table('asset_ownerships')
                ->whereIn('asset_id', self::householdIds('assets', $householdId)),
            'asset_valuations' => DB::table('asset_valuations')
                ->whereIn('asset_id', self::householdIds('assets', $householdId)),
            'deposit_details' => DB::table('deposit_details')
                ->whereIn('investment_asset_id', self::householdIds('investment_assets', $householdId)),
            'investment_valuations' => DB::table('investment_valuations')
                ->whereIn('investment_asset_id', self::householdIds('investment_assets', $householdId)),
            'goal_contributions' => DB::table('goal_contributions')
                ->whereIn('goal_id', self::householdIds('goals', $householdId)),
            'transaction_splits' => DB::table('transaction_splits')
                ->whereIn('transaction_id', self::householdIds('transactions', $householdId)),
            'raw_import_rows' => DB::table('raw_import_rows')
                ->whereIn('import_batch_id', self::householdIds('import_batches', $householdId)),
            'account_holders' => DB::table('account_holders')
                ->whereIn('account_id', self::householdIds('accounts', $householdId)),
            default => DB::table($table)->where('household_id', $householdId),
        };
    }

    private static function householdIds(string $table, int $householdId): Builder
    {
        return DB::table($table)->select('id')->where('household_id', $householdId);
    }

    /**
     * @return list<string>
     */
    public static function userColumnsFor(string $table): array
    {
        return self::USER_COLUMNS[$table] ?? [];
    }

    /**
     * @return list<string>
     */
    public static function requiredUserColumnsFor(string $table): array
    {
        return self::REQUIRED_USER_COLUMNS[$table] ?? [];
    }
}
