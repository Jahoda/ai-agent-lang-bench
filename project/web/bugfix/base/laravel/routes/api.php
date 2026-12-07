<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\RateController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TokenController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['status' => 'ok']);

Route::post('/users', [UserController::class, 'store']);
Route::post('/tokens', [TokenController::class, 'store']);

Route::middleware('auth:api')->group(function () {
    Route::delete('/tokens/current', [TokenController::class, 'destroy']);
    Route::get('/me', [UserController::class, 'me']);

    Route::get('/rates', [RateController::class, 'index']);
    Route::put('/rates/{currency}', [RateController::class, 'update']);

    Route::get('/accounts', [AccountController::class, 'index']);
    Route::post('/accounts', [AccountController::class, 'store']);
    Route::get('/accounts/{account}', [AccountController::class, 'show']);
    Route::get('/accounts/{account}/transactions', [TransactionController::class, 'index']);
    Route::post('/accounts/{account}/transactions', [TransactionController::class, 'store']);

    Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->whereNumber('transaction');
    Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy'])->whereNumber('transaction');

    Route::post('/transfers', [TransferController::class, 'store']);

    Route::get('/reports/{month}', [ReportController::class, 'show']);
});
