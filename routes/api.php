<?php

use App\Http\Controllers\Api\Admin\LoginLockoutController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\ApplicationContextController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\LoginAssistanceController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Categories\ListCategoriesController;
use App\Http\Controllers\Api\Entries\CreateEntryController;
use App\Http\Controllers\Api\Entries\ListEntriesController;
use App\Http\Controllers\Api\Entries\ListEntryDiscussionsController;
use App\Http\Controllers\Api\Statuses\ListStatusesController;
use App\Http\Controllers\Api\UserGroups\ListUserGroupsController;
use App\Http\Controllers\HealthCheckController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('/healthcheck', HealthCheckController::class);
Route::get('/application-context', ApplicationContextController::class);
Route::post('/login-assistance', LoginAssistanceController::class);

Route::post('/register', RegisterController::class)->middleware('guest');
Route::post('/login', LoginController::class)->middleware(['guest', 'throttle:password-login']);
Route::post('/auth', AuthController::class)->middleware(['guest', 'throttle:password-login']);

Route::get('/user', MeController::class)->middleware('auth:sanctum');
Route::get('/user/name', [MeController::class, 'name'])->middleware('auth:sanctum');
Route::patch('/user/name', [MeController::class, 'updateName'])
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->middleware('auth:sanctum');

Route::post('/logout', LogoutController::class)->middleware('auth:sanctum');

Route::get('/user/admin-access', [MeController::class, 'adminAccess'])
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->middleware('auth:sanctum');

Route::prefix('admin')
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->middleware(['auth:sanctum', 'can:manage-login-lockouts'])
    ->group(function () {
        // HEAD checks permission. The controller authorises GET before loading users.
        Route::get('/users', [UserController::class, 'index'])->withoutMiddleware('can:manage-login-lockouts');
        Route::get('/users/{user}/events', [UserController::class, 'events'])->whereNumber('user');
        Route::get('/login-lockouts', [LoginLockoutController::class, 'index']);
        Route::post('/login-lockouts/{id}/unlock', [LoginLockoutController::class, 'unlock'])->whereNumber('id');
    });

Route::get('/categories', ListCategoriesController::class);
Route::get('/statuses', ListStatusesController::class);
Route::get('/user-groups', ListUserGroupsController::class);

Route::get('/entries', ListEntriesController::class);
Route::post('/entries', CreateEntryController::class)->middleware('auth:sanctum');
Route::get('/entries/{entry}/discussions', ListEntryDiscussionsController::class);
