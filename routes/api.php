<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\UserSettingController;
use App\Http\Controllers\Api\V1\AccountDeletionRequestController;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
            Route::delete('/account', [AuthController::class, 'deleteAccount']);
            Route::post('/delete-account', [AuthController::class, 'deleteAccount']);
        });
    });

    Route::prefix('privacy/account-deletion-requests')->group(function () {
        Route::post('/', [AccountDeletionRequestController::class, 'store'])
            ->middleware('throttle:10,1');
        Route::post('/confirm', [AccountDeletionRequestController::class, 'confirm'])
            ->middleware('throttle:20,1');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::put('/profile', [ProfileController::class, 'update']);
        Route::patch('/profile', [ProfileController::class, 'update']);

        Route::get('/settings', [UserSettingController::class, 'show']);
        Route::put('/settings', [UserSettingController::class, 'update']);
        Route::patch('/settings', [UserSettingController::class, 'update']);
        Route::post('/settings', [UserSettingController::class, 'update']);

        Route::apiResource('clients', ClientController::class);

        Route::apiResource('products', ProductController::class);
        Route::patch('products/{product}/price', [ProductController::class, 'updatePrice'])
            ->name('products.price');
        Route::patch('products/{product}/stock', [ProductController::class, 'adjustStock'])
            ->name('products.stock');

        Route::apiResource('invoices', InvoiceController::class);
    });

    Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();

        return response()->json(['message' => 'Email verified.']);
    })->middleware(['auth:sanctum', 'signed'])->name('verification.verify');
});