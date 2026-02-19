<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RepairRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('login', [AuthController::class, 'login']);

    Route::middleware('auth:api')->group(function (): void {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('auth:api')->group(function (): void {
    Route::get('masters', [RepairRequestController::class, 'masters']);
    Route::post('requests', [RepairRequestController::class, 'store']);
    Route::get('requests', [RepairRequestController::class, 'index']);
    Route::patch('requests/{requestModel}/assign', [RepairRequestController::class, 'assign']);
    Route::patch('requests/{requestModel}/cancel', [RepairRequestController::class, 'cancel']);
    Route::patch('requests/{requestModel}/take', [RepairRequestController::class, 'take']);
    Route::patch('requests/{requestModel}/complete', [RepairRequestController::class, 'complete']);
    Route::get('requests/{requestModel}/events', [RepairRequestController::class, 'events']);
});
