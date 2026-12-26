<?php

use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\ApplicationContextController;
use App\Http\Controllers\Api\Categories\ListCategoriesController;
use App\Http\Controllers\Api\Entries\ListEntriesController;
use App\Http\Controllers\Api\Entries\ListEntryDiscussionsController;
use App\Http\Controllers\Api\Entries\CreateEntryController;
use App\Http\Controllers\Api\Statuses\ListStatusesController;
use App\Http\Controllers\Api\UserGroups\ListUserGroupsController;
use Illuminate\Support\Facades\Route;

Route::get('/healthcheck', HealthCheckController::class);
Route::get('/application-context', ApplicationContextController::class);

Route::post('/register', RegisterController::class)->middleware('guest');
Route::post('/login', LoginController::class)->middleware('guest');
Route::post('/auth', AuthController::class)->middleware('guest');

Route::get('/user', MeController::class)->middleware('auth:sanctum');

Route::post('/logout', LogoutController::class)->middleware('auth:sanctum');

Route::get('/categories', ListCategoriesController::class);
Route::get('/statuses', ListStatusesController::class);
Route::get('/user-groups', ListUserGroupsController::class);


Route::get('/entries', ListEntriesController::class);
Route::post('/entries', CreateEntryController::class)->middleware('auth:sanctum');
Route::get('/entries/{entry}/discussions', ListEntryDiscussionsController::class);
