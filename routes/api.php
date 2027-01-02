<?php

use App\Http\Controllers\Api\Admin\LoginLockoutController;
use App\Http\Controllers\Api\Admin\CategoryController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\ApplicationContextController;
use App\Http\Controllers\Api\Auth\LoginAssistanceController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Categories\ListCategoriesController;
use App\Http\Controllers\Api\Entries\CreateEntryController;
use App\Http\Controllers\Api\Entries\DeleteEntryController;
use App\Http\Controllers\Api\Entries\ListEntriesController;
use App\Http\Controllers\Api\Entries\ListEntryDiscussionsController;
use App\Http\Controllers\Api\Entries\ListMyEntriesController;
use App\Http\Controllers\Api\Entries\UpdateEntryController;
use App\Http\Controllers\Api\Statuses\ListStatusesController;
use App\Http\Controllers\Api\UserGroups\ListUserGroupsController;
use App\Http\Controllers\HealthCheckController;
use Illuminate\Support\Facades\Route;

Route::get('/healthcheck', HealthCheckController::class);
Route::get('/application-context', ApplicationContextController::class);
Route::post('/login-assistance', LoginAssistanceController::class);

Route::post('/register', RegisterController::class)->middleware('guest');
Route::post('/login', LoginController::class)->middleware(['guest', 'throttle:password-login']);
Route::post('/auth', LoginController::class)->middleware(['guest', 'throttle:password-login']);

Route::get('/user', MeController::class)->middleware('auth:sanctum');
Route::get('/user/entries', ListMyEntriesController::class)->middleware('auth:sanctum');
Route::get('/user/name', [MeController::class, 'name'])->middleware('auth:sanctum');
Route::patch('/user/name', [MeController::class, 'updateName'])
    ->middleware('auth:sanctum');

Route::post('/logout', LogoutController::class)->middleware('auth:sanctum');

Route::get('/user/admin-access', [MeController::class, 'adminAccess'])
    ->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'can:is-admin'])
    ->group(function () {
        Route::get('/admin/users', [UserController::class, 'index']);
        Route::post('/admin/categories', [CategoryController::class, 'store']);
        Route::post('/admin/categories/{categoryId}', [CategoryController::class, 'update'])->whereNumber('categoryId');
        Route::get('/admin/users/{user}/events', [UserController::class, 'events'])->whereNumber('user');
        Route::post('/admin/users/{user}/promote', [UserController::class, 'promote'])->whereNumber('user');
        Route::post('/admin/users/{user}/revoke-admin', [UserController::class, 'revokeAdmin'])->whereNumber('user');
        Route::post('/admin/users/{user}/disable', [UserController::class, 'disable'])->whereNumber('user');
        Route::post('/admin/users/{user}/enable', [UserController::class, 'enable'])->whereNumber('user');
        Route::get('/admin/login-lockouts', [LoginLockoutController::class, 'index']);
        Route::post('/admin/login-lockouts/{id}/unlock', [LoginLockoutController::class, 'unlock'])->whereNumber('id');
    });

Route::get('/categories', ListCategoriesController::class);
Route::get('/statuses', ListStatusesController::class);
Route::get('/user-groups', ListUserGroupsController::class);

Route::get('/entries', ListEntriesController::class);
Route::post('/entries', CreateEntryController::class)->middleware('auth:sanctum');
Route::middleware('auth:sanctum')
    ->group(function () {
        Route::put('/entries/{entry_id}', UpdateEntryController::class)->whereNumber('entry_id');
        Route::post('/entries/{entry_id}/delete-confirmation', [DeleteEntryController::class, 'confirm'])
            ->whereNumber('entry_id')->middleware('throttle:5,1,entry-confirm:');
        Route::post('/entries/{entry_id}/delete', [DeleteEntryController::class, 'reject'])->whereNumber('entry_id');
    });
Route::get('/entries/{entry}/discussions', ListEntryDiscussionsController::class);
