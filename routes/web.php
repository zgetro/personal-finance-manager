<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Ai\AiAssistantController;
use App\Http\Controllers\Assets\AssetAssignmentController;
use App\Http\Controllers\Assets\AssetController;
use App\Http\Controllers\Assets\AssetOwnershipController;
use App\Http\Controllers\Assets\AssetValuationController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InvestmentController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Settings\AiIntegrationController;
use App\Http\Controllers\Settings\AiRoutingController;
use App\Http\Controllers\Settings\AiRuleController;
use App\Http\Controllers\Settings\AiUsageController;
use App\Http\Controllers\Settings\ApiTokenController;
use App\Http\Controllers\Settings\HouseholdController;
use App\Http\Controllers\Settings\LicenseController;
use App\Http\Controllers\Settings\PluginController;
use App\Http\Controllers\Settings\PrivacyController;
use App\Http\Controllers\Settings\SnapshotController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.accept');
Route::post('invitations/{token}', [InvitationController::class, 'accept'])->name('invitations.store');

Route::middleware('auth')->group(function () {
    Route::inertia('register/passkey', 'auth/passkey-setup')->name('passkeys.setup');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('setup', [SetupController::class, 'create'])->name('setup');
    Route::post('setup', [SetupController::class, 'store'])->name('setup.store');

    Route::middleware('household')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('ai', [AiAssistantController::class, 'index'])->name('ai.index');
        Route::post('ai/generate', [AiAssistantController::class, 'generate'])->name('ai.generate');
        Route::post('ai/accept', [AiAssistantController::class, 'accept'])->name('ai.accept');

        Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::get('accounts/{account}', [AccountController::class, 'show'])->name('accounts.show');
        Route::patch('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
        Route::patch('accounts/{account}/archive', [AccountController::class, 'archive'])->name('accounts.archive');

        Route::post('transactions/bulk-verify', [TransactionController::class, 'bulkVerify'])->name('transactions.bulk-verify');
        Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::post('transactions', [TransactionController::class, 'store'])->name('transactions.store');
        Route::get('transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
        Route::patch('transactions/{transaction}', [TransactionController::class, 'update'])->name('transactions.update');
        Route::post('transactions/{transaction}/verify', [TransactionController::class, 'verify'])->name('transactions.verify');
        Route::post('transactions/{transaction}/reject', [TransactionController::class, 'reject'])->name('transactions.reject');
        Route::delete('transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');

        Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
        Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
        Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
        Route::post('imports/{import}/commit', [ImportController::class, 'commit'])->name('imports.commit');

        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        Route::post('categories/rules', [CategoryController::class, 'storeRule'])->name('categories.rules.store');
        Route::delete('categories/rules/{rule}', [CategoryController::class, 'destroyRule'])->name('categories.rules.destroy');

        Route::get('budgets', [BudgetController::class, 'index'])->name('budgets.index');
        Route::post('budgets', [BudgetController::class, 'store'])->name('budgets.store');
        Route::patch('budgets/{budget}', [BudgetController::class, 'update'])->name('budgets.update');
        Route::delete('budgets/{budget}', [BudgetController::class, 'destroy'])->name('budgets.destroy');
        Route::get('budgets/{budget}/transactions', [BudgetController::class, 'transactions'])->name('budgets.transactions');
        Route::post('budgets/chat', [BudgetController::class, 'chat'])->name('budgets.chat');

        Route::get('goals', [GoalController::class, 'index'])->name('goals.index');
        Route::post('goals', [GoalController::class, 'store'])->name('goals.store');
        Route::patch('goals/{goal}', [GoalController::class, 'update'])->name('goals.update');
        Route::delete('goals/{goal}', [GoalController::class, 'destroy'])->name('goals.destroy');
        Route::post('goals/{goal}/contributions', [GoalController::class, 'storeContribution'])->name('goals.contributions.store');

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');

        Route::get('investments', [InvestmentController::class, 'index'])->name('investments.index');
        Route::post('investments', [InvestmentController::class, 'store'])->name('investments.store');
        Route::post('investments/{asset}/valuations', [InvestmentController::class, 'storeValuation'])->name('investments.valuations.store');
        Route::delete('investments/{asset}', [InvestmentController::class, 'destroy'])->name('investments.destroy');

        Route::prefix('assets')->name('assets.')->group(function () {
            Route::middleware('plugin.enabled:assets-net-worth')->group(function () {
                Route::get('/', [AssetController::class, 'index'])->name('index');
                Route::get('all', [AssetController::class, 'all'])->name('all');
                Route::get('create', [AssetController::class, 'create'])->name('create');
                Route::post('/', [AssetController::class, 'store'])->name('store');
                Route::get('{asset}', [AssetController::class, 'show'])->name('show');
                Route::patch('{asset}', [AssetController::class, 'update'])->name('update');
                Route::post('{asset}/archive', [AssetController::class, 'archive'])->name('archive');

                Route::post('{asset}/valuations', [AssetValuationController::class, 'store'])->name('valuations.store');
                Route::post('{asset}/valuations/{valuation}/approve', [AssetValuationController::class, 'approve'])->name('valuations.approve');
                Route::post('{asset}/valuations/{valuation}/reject', [AssetValuationController::class, 'reject'])->name('valuations.reject');

                Route::post('{asset}/ownerships', [AssetOwnershipController::class, 'store'])->name('ownerships.store');
                Route::delete('{asset}/ownerships/{ownership}', [AssetOwnershipController::class, 'destroy'])->name('ownerships.destroy');

                Route::post('{asset}/assignments', [AssetAssignmentController::class, 'store'])->name('assignments.store');
                Route::delete('{asset}/assignments/{assignment}', [AssetAssignmentController::class, 'destroy'])->name('assignments.destroy');
            });
        });

        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('household', [HouseholdController::class, 'edit'])->name('household.edit');
            Route::patch('household', [HouseholdController::class, 'update'])->name('household.update');
            Route::post('household/invitations', [HouseholdController::class, 'storeInvitation'])->name('household.invitations.store');
            Route::delete('household/invitations/{invitation}', [HouseholdController::class, 'destroyInvitation'])->name('household.invitations.destroy');
            Route::patch('household/members/{member}', [HouseholdController::class, 'updateMember'])->name('household.members.update');
            Route::delete('household/members/{member}', [HouseholdController::class, 'destroyMember'])->name('household.members.destroy');

            Route::get('privacy', [PrivacyController::class, 'edit'])->name('privacy.edit');
            Route::patch('privacy', [PrivacyController::class, 'update'])->name('privacy.update');

            Route::get('plugins', [PluginController::class, 'index'])->name('plugins.index');
            Route::patch('plugins/{key}/toggle', [PluginController::class, 'toggle'])->name('plugins.toggle');
            Route::post('plugins/{key}/check', [PluginController::class, 'check'])->name('plugins.check');
            Route::put('plugins/{key}/dependencies/{dependency}/key', [PluginController::class, 'storeDependencyKey'])->name('plugins.dependencies.key.store');
            Route::delete('plugins/{key}/dependencies/{dependency}/key', [PluginController::class, 'destroyDependencyKey'])->name('plugins.dependencies.key.destroy');

            Route::prefix('backups')
                ->name('backups.')
                ->middleware('plugin.enabled:backups-snapshots')
                ->group(function () {
                    Route::get('/', [SnapshotController::class, 'index'])->name('index');
                    Route::post('/', [SnapshotController::class, 'store'])->name('store');
                    Route::patch('schedule', [SnapshotController::class, 'updateSchedule'])->name('schedule.update');
                    Route::get('{snapshot}/download', [SnapshotController::class, 'download'])->name('download');
                    Route::patch('{snapshot}/pin', [SnapshotController::class, 'togglePin'])->name('pin');
                    Route::delete('{snapshot}', [SnapshotController::class, 'destroy'])->name('destroy');
                    Route::get('{snapshot}/preflight', [SnapshotController::class, 'preflight'])->name('preflight');
                    Route::post('{snapshot}/restore', [SnapshotController::class, 'restore'])->name('restore');
                    Route::post('restores/{restore}/undo', [SnapshotController::class, 'undo'])->name('undo');
                });

            Route::get('license', [LicenseController::class, 'index'])->name('license.index');
            Route::post('license', [LicenseController::class, 'store'])->name('license.store');
            Route::delete('license', [LicenseController::class, 'destroy'])->name('license.destroy');

            Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
            Route::post('api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
            Route::delete('api-tokens/{token}', [ApiTokenController::class, 'destroy'])->name('api-tokens.destroy');

            Route::prefix('ai')->name('ai.')->group(function () {
                Route::get('/', [AiIntegrationController::class, 'index'])->name('index');
                Route::post('providers', [AiIntegrationController::class, 'store'])->name('providers.store');
                Route::patch('providers/{connection}', [AiIntegrationController::class, 'update'])->name('providers.update');
                Route::post('providers/{connection}/test', [AiIntegrationController::class, 'test'])->name('providers.test');
                Route::post('providers/{connection}/models', [AiIntegrationController::class, 'refreshModels'])->name('providers.models');
                Route::post('providers/{connection}/enable', [AiIntegrationController::class, 'enable'])->name('providers.enable');
                Route::post('providers/{connection}/disable', [AiIntegrationController::class, 'disable'])->name('providers.disable');
                Route::delete('providers/{connection}', [AiIntegrationController::class, 'destroy'])->name('providers.destroy');

                Route::get('routing', [AiRoutingController::class, 'index'])->name('routing.index');
                Route::patch('routing', [AiRoutingController::class, 'update'])->name('routing.update');

                Route::get('usage', [AiUsageController::class, 'index'])->name('usage.index');
                Route::get('usage/{aiRequest}', [AiUsageController::class, 'show'])->name('usage.show');

                Route::get('rules', [AiRuleController::class, 'index'])->name('rules.index');
                Route::post('rules/generate', [AiRuleController::class, 'generate'])->name('rules.generate');
                Route::post('rules/{candidate}/review', [AiRuleController::class, 'review'])->name('rules.review');
                Route::post('rules/{candidate}/dry-run', [AiRuleController::class, 'dryRun'])->name('rules.dry-run');
                Route::post('rules/{candidate}/publish', [AiRuleController::class, 'publish'])->name('rules.publish');
                Route::post('rules/{rule}/disable', [AiRuleController::class, 'disable'])->name('rules.disable');
                Route::post('rules/{rule}/rollback', [AiRuleController::class, 'rollback'])->name('rules.rollback');
            });
        });
    });
});

require __DIR__.'/settings.php';
