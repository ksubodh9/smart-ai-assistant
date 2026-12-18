<?php

use Illuminate\Support\Facades\Route;
use Subodh\SmartAiAssistant\Http\Controllers\ErrorHelpController;
use Subodh\SmartAiAssistant\Http\Controllers\EscalationController;
use Subodh\SmartAiAssistant\Http\Controllers\FaqController;
use Subodh\SmartAiAssistant\Http\Controllers\MessageController;
use Subodh\SmartAiAssistant\Http\Controllers\NoticeController;
use Subodh\SmartAiAssistant\Http\Controllers\RecordController;

Route::group([
    'prefix' => 'smart-assistant',
    // Host middleware (session, auth) runs first, then the package rate limit
    'middleware' => array_merge(
        (array) config('smart-ai-assistant.middleware', ['web']),
        ['throttle:smart-assistant']
    ),
], function () {
    Route::post('/help', [ErrorHelpController::class, 'store'])->name('smart-assistant.help');
    Route::post('/message', [MessageController::class, 'store'])->name('smart-assistant.message');
    Route::post('/escalate', [EscalationController::class, 'store'])->name('smart-assistant.escalate');
    Route::get('/notices', [NoticeController::class, 'index'])->name('smart-assistant.notices');
    Route::get('/open-items', [RecordController::class, 'index'])->name('smart-assistant.open-items');
    Route::post('/record', [RecordController::class, 'show'])->name('smart-assistant.record');
    Route::post('/faq', [FaqController::class, 'show'])->name('smart-assistant.faq');
});
