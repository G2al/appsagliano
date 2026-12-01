<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DestinationController;
use App\Http\Controllers\Api\MaintenanceController;
use App\Http\Controllers\Api\MovementController;
use App\Http\Controllers\Api\PlatformController;
use App\Http\Controllers\Api\StationCardController;
use App\Http\Controllers\Api\StationController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\TripController;
use App\Http\Controllers\Api\UserDocumentController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\VerificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Consentite anche a chi deve ancora completare l'onboarding (non approvato
// o con cambio password obbligatorio): servono proprio a completarlo.
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

    Route::get('/verification/status', [VerificationController::class, 'status']);
    Route::post('/verification', [VerificationController::class, 'submit']);
    Route::post('/verification/confirm', [VerificationController::class, 'confirm']);
});

Route::middleware(['auth:sanctum', 'onboarded'])->group(function () {
    Route::get('/movements', [MovementController::class, 'index']);
    Route::get('/movements/km-start', [MovementController::class, 'kmStart']);
    Route::post('/movements', [MovementController::class, 'store']);
    Route::put('/movements/{movement}', [MovementController::class, 'update']);

    Route::get('/stations', [StationController::class, 'index']);
    Route::post('/stations/{station}/cards', [StationCardController::class, 'store']);
    Route::get('/vehicles', [VehicleController::class, 'index']);
    Route::post('/vehicles', [VehicleController::class, 'store']);

    Route::get('/suppliers', [SupplierController::class, 'index']);
    Route::get('/maintenances', [MaintenanceController::class, 'index']);
    Route::post('/maintenances', [MaintenanceController::class, 'store']);
    Route::put('/maintenances/{maintenance}', [MaintenanceController::class, 'update']);

    Route::get('/platforms', [PlatformController::class, 'index']);
    Route::get('/destinations', [DestinationController::class, 'index']);
    Route::post('/destinations', [DestinationController::class, 'store']);
    Route::get('/trips', [TripController::class, 'index']);
    Route::get('/trips/schedule', [TripController::class, 'schedule']);
    Route::post('/trips', [TripController::class, 'store']);
    Route::post('/trips/calculate-distance', [TripController::class, 'calculateDistance']);
    Route::put('/trips/{trip}', [TripController::class, 'update']);

    Route::get('/documents', [UserDocumentController::class, 'index']);
    Route::post('/documents/files/{file}/open', [UserDocumentController::class, 'open']);
    Route::get('/documents/files/{file}/download', [UserDocumentController::class, 'download']);
});
