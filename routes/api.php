<?php

use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\SettingController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 routes (prefix /api/v1)
|--------------------------------------------------------------------------
|
| Contract: docs/api-spec.md. Every non-public route must carry auth:sanctum
| and either a panel guard or a permission (enforced by tests/Feature/RouteGuardTest).
|
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {

    // Auth (public part)
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset')->name('forgot-password');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset')->name('reset-password');
    });

    // Auth (any signed-in, active user)
    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->prefix('auth')->name('auth.')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('logout-all', [AuthController::class, 'logoutAll'])->name('logout-all');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::match(['put', 'post'], 'profile', [AuthController::class, 'updateProfile'])->name('profile');
        Route::put('password', [AuthController::class, 'changePassword'])->name('password');
    });

    // Admin panel
    Route::middleware(['auth:sanctum', 'active', 'panel:admin', 'throttle:api'])->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('dashboard/summary', [DashboardController::class, 'summary'])->middleware('can:dashboard.overview.read')->name('dashboard.summary');

        // Administrators
        Route::get('admins', [AdminController::class, 'index'])->middleware('can:admins.accounts.read')->name('admins.index');
        Route::post('admins', [AdminController::class, 'store'])->middleware('can:admins.accounts.create')->name('admins.store');
        Route::get('admins/{admin}', [AdminController::class, 'show'])->middleware('can:admins.accounts.read')->name('admins.show');
        Route::match(['put', 'patch'], 'admins/{admin}', [AdminController::class, 'update'])->middleware('can:admins.accounts.update')->name('admins.update');
        Route::put('admins/{admin}/status', [AdminController::class, 'status'])->middleware('can:admins.accounts.update')->name('admins.status');
        Route::delete('admins/{admin}', [AdminController::class, 'destroy'])->middleware('can:admins.accounts.delete')->name('admins.destroy');

        // Roles & permissions
        Route::get('permissions/catalog', [RoleController::class, 'catalog'])->middleware('can:admins.roles.read')->name('permissions.catalog');
        Route::get('options/roles', [RoleController::class, 'options'])->middleware('can:admins.accounts.read')->name('options.roles');
        Route::get('roles', [RoleController::class, 'index'])->middleware('can:admins.roles.read')->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->middleware('can:admins.roles.create')->name('roles.store');
        Route::get('roles/{role}', [RoleController::class, 'show'])->middleware('can:admins.roles.read')->name('roles.show');
        Route::match(['put', 'patch'], 'roles/{role}', [RoleController::class, 'update'])->middleware('can:admins.roles.update')->name('roles.update');
        Route::put('roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->middleware('can:admins.roles.update')->name('roles.permissions');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('can:admins.roles.delete')->name('roles.destroy');

        // Settings
        Route::get('settings/{group}', [SettingController::class, 'show'])->middleware('can:settings.general.read')->name('settings.show');
        Route::put('settings/{group}', [SettingController::class, 'update'])->middleware('can:settings.general.update')->name('settings.update');

        // Logs
        Route::get('activity-logs', [ActivityLogController::class, 'index'])->middleware('can:logs.activity.read')->name('activity-logs.index');
    });
});
