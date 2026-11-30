<?php

use App\Http\Controllers\DashboardController as D;
use App\Http\Controllers\OAuthController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\DashAuth;
use Illuminate\Support\Facades\Route;

Route::view('/privacy', 'privacy');
Route::get('/login', [D::class, 'loginForm']);
Route::post('/login', [D::class, 'login']);
Route::get('/logout', [D::class, 'logout']);
Route::post('/webhooks/razorpay', [WebhookController::class, 'razorpay'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);

Route::middleware(DashAuth::class)->group(function () {
    Route::get('/', [D::class, 'home']);
    Route::get('/lead/{lead}', [D::class, 'lead']);
    Route::post('/lead/{lead}', [D::class, 'update']);
    Route::post('/lead/{lead}/final-invoice', [D::class, 'finalInvoice']);
    Route::post('/draft/{draft}/approve', [D::class, 'approve']);
    Route::post('/draft/{draft}/reject', [D::class, 'reject']);
    Route::post('/draft/{draft}/rewrite', [D::class, 'rewrite']);
    Route::post('/draft/{draft}/edit', [D::class, 'edit']);
    Route::post('/alert/{alert}/done', [D::class, 'alertDone']);
    Route::post('/check', [D::class, 'checkNow']);
    Route::get('/mailboxes', [D::class, 'mailboxes']);
    Route::get('/oauth/google/start', [OAuthController::class, 'start']);
    Route::get('/oauth/google/callback', [OAuthController::class, 'callback']);
    Route::get('/test-inbox', [D::class, 'testInbox']);
    Route::post('/test-lead', [D::class, 'testLead']);
});
