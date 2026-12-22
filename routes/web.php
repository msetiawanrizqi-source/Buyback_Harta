<?php

use App\Http\Controllers\PrinterController;
use App\Http\Controllers\QremVerifyController;
use App\Http\Controllers\UpdateProfileController;
use App\Http\Controllers\UpdateProfilePasswordController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::post('/buyback/qr/verify', [QremVerifyController::class, 'verify'])
    ->name('buyback.qr.verify')
    ->middleware(['auth', 'can:buyback.scan']);

Route::middleware('auth')->group(function (): void {
    Route::post('/admin/profile', UpdateProfileController::class)
        ->name('admin.profile.update');
    Route::post('/admin/profile/password', UpdateProfilePasswordController::class)
        ->name('admin.profile.password.update');

    Route::get('/admin/buyback-transactions/{transaction}/receipt', [PrinterController::class, 'deviceReceipt'])
        ->name('buyback.transactions.receipt.device');
    Route::get('/admin/buyback-transactions/{transaction}/receipt/{printer}', [PrinterController::class, 'receipt'])
        ->name('buyback.transactions.receipt');
});
