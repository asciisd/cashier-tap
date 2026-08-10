<?php

use Asciisd\Cashier\Http\Controllers\ReceiptController;
use Asciisd\Cashier\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function () {
    Route::get('receipt', [ReceiptController::class, 'show'])
        ->name('receipt');
});

Route::post('webhook', [WebhookController::class, 'handleWebhook'])->name('webhook');
