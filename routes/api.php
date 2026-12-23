<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\RecordController;
use App\Http\Middleware\EnsureApiUserIsActive;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:api-login');

    Route::middleware(['auth:sanctum', EnsureApiUserIsActive::class])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/user', [AuthController::class, 'user']);
        Route::get('/projects', [ProjectController::class, 'index']);
        Route::get('/projects/{uuid}/published', [ProjectController::class, 'published']);
        Route::get('/projects/{uuid}/versions/{version}/images/{image}', [ProjectController::class, 'image'])
            ->whereNumber('version')->whereNumber('image')->name('api.projects.images');
        Route::post('/records', [RecordController::class, 'store'])->name('api.records.store');
        Route::get('/records/{uuid}/photos/{photoUuid}', [RecordController::class, 'photo'])->name('api.records.photos');
    });
});
