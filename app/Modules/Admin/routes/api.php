<?php

use App\Modules\Admin\Http\Controllers\API\V1\TenantController;
use Illuminate\Support\Facades\Route;

Route::middleware('api')
    ->prefix('api/v1/admin')
    ->name('api.v1.admin.')
    ->group(function (): void {
        Route::apiResource('tenants', TenantController::class);
    });
