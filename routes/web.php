<?php

use App\Http\Controllers\DashboardController as D;
use App\Http\Controllers\OAuthController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\DashAuth;
use Illuminate\Support\Facades\Route;

Route::view('/privacy', 'privacy');
// UptimeRobot isse har 5 min dekhta hai: 200 = sab chal raha, 503 = kuch ruka (koi andar ki jaankari nahi dikhti)
Route::get('/health', function () {
    $p = [];
    $last = \App\Services\Kv::get('last_tick');
    if (! $last || \Carbon\Carbon::parse($last)->lt(now()->subMinutes(20))) $p[] = 'check 20 min se nahi chala (cron/server)';
    $res = json_decode((string) \App\Services\Kv::get('last_tick_result'), true) ?: [];
    foreach (['sender', 'inbox', 'sent', 'send', 'send2'] as $k) if (is_string($res[$k] ?? null) && str_starts_with($res[$k], 'ERROR')) $p[] = "$k step fail";
    if (\App\Models\Alert::where('done', false)->where('text', 'like', 'Claude abhi kaam nahi%')->where('created_at', '>=', now()->subHours(2))->exists()) $p[] = 'Claude band';
    return response($p ? 'PROBLEM: '.implode('; ', $p) : 'HEALTHY', $p ? 503 : 200)->header('Content-Type', 'text/plain')->header('Cache-Control', 'no-store');
});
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
    Route::get('/brain', [D::class, 'brain']);
    Route::post('/brain/add', [D::class, 'brainAdd']);
    Route::post('/lesson/{lesson}/{act}', [D::class, 'lesson'])->whereIn('act', ['approve', 'reject', 'retire']);
    Route::get('/mailboxes', [D::class, 'mailboxes']);
    Route::get('/oauth/google/start', [OAuthController::class, 'start']);
    Route::get('/oauth/google/callback', [OAuthController::class, 'callback']);
    Route::get('/test-inbox', [D::class, 'testInbox']);
    Route::post('/test-lead', [D::class, 'testLead']);
});
