<?php

use App\Http\Controllers\PrinterController;
use App\Http\Controllers\QremVerifyController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::post('/buyback/qr/verify', [QremVerifyController::class, 'verify'])
    ->name('buyback.qr.verify')
    ->middleware(['auth', 'can:buyback.scan']);

Route::middleware('auth')->group(function (): void {
    Route::get('/admin/buyback-transactions/{transaction}/receipt', [PrinterController::class, 'deviceReceipt'])
        ->name('buyback.transactions.receipt.device');
    Route::get('/admin/buyback-transactions/{transaction}/receipt/{printer}', [PrinterController::class, 'receipt'])
        ->name('buyback.transactions.receipt');
});
