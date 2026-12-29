<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceActivationController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\RecordController;
use App\Http\Middleware\AuthenticateProjectDevice;
use App\Http\Middleware\EnsureApiUserIsActive;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:api-login');
    Route::post('/device-activations', [DeviceActivationController::class, 'store'])
        ->middleware('throttle:device-activation');

    Route::prefix('device')->middleware(AuthenticateProjectDevice::class)->group(function () {
        Route::get('/', [ProjectController::class, 'device']);
        Route::get('/workers', [ProjectController::class, 'workers']);
        Route::get('/projects', [ProjectController::class, 'index']);
        Route::get('/projects/{uuid}/workers', [ProjectController::class, 'workers']);
        Route::get('/projects/{uuid}/published', [ProjectController::class, 'published']);
        Route::get('/projects/{uuid}/versions/{version}/images/{image}', [ProjectController::class, 'image'])
            ->whereNumber('version')->whereNumber('image')->name('api.device.projects.images');
        Route::post('/records', [RecordController::class, 'store'])->name('api.device.records.store');
    });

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
