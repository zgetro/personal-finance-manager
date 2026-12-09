<?php

use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\ApiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['api.token', 'throttle:60,1'])->prefix('v1')->name('api.v1.')->group(function () {
    Route::get('me', [ApiController::class, 'me'])->name('me');
    Route::get('accounts', [ApiController::class, 'accounts'])->name('accounts');
    Route::get('transactions', [ApiController::class, 'transactions'])->name('transactions');
    Route::get('categories', [ApiController::class, 'categories'])->name('categories');
    Route::get('reports/cash-flow', [ApiController::class, 'cashFlow'])->name('cash-flow');

    Route::get('ai/providers', [AiController::class, 'providers'])->name('ai.providers');
    Route::get('ai/tasks', [AiController::class, 'tasks'])->name('ai.tasks');
    Route::get('ai/usage', [AiController::class, 'usage'])->name('ai.usage');
    Route::post('ai/planning/suggest', [AiController::class, 'plan'])->name('ai.planning.suggest');
    Route::get('ai/planning/requests/{aiRequest}', [AiController::class, 'planStatus'])->name('ai.planning.status');
});
