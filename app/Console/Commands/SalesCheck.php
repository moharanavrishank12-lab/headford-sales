<?php

namespace App\Console\Commands;

use App\Models\Mailbox;
use App\Services\GmailMailPort;
use App\Services\Razorpay;
use App\Services\SenderBridge;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/** Setup check: kya jud gaya, kya baaki hai */
class SalesCheck extends Command
{
    protected $signature = 'sales:check';
    protected $description = 'Setup check';

    public function handle(): int
    {
        $ok = fn ($c, $m) => $this->line(($c ? '  OK   ' : '  MISS ').$m);
        $live = config('sales.mode') === 'live';
        // Test mode mein Google/mailbox ki zarurat nahi (nakli inbox chalta hai): "BAAD" dikhao, MISS nahi
        $later = fn ($c, $m) => $live ? $ok($c, $m) : $this->line(($c ? '  OK   ' : '  BAAD ').$m.($c ? '' : ' - sirf live mode mein chahiye'));
        $ok(config('sales.mode') === 'test' || config('sales.mode') === 'live', 'Mode: '.config('sales.mode'));
        $ok(strlen((string) config('sales.dashboard_password')) >= 10, 'Dashboard password (10+ akshar)');
        $ok(str_starts_with((string) config('sales.claude_key'), 'sk-ant-api'), 'Claude API key (sk-ant-api...)');
        if (config('sales.claude_key')) {
            $r = Http::withHeaders(['x-api-key' => config('sales.claude_key'), 'anthropic-version' => '2023-06-01'])->timeout(60)
                ->post('https://api.anthropic.com/v1/messages', ['model' => config('sales.claude_model'), 'max_tokens' => 10, 'messages' => [['role' => 'user', 'content' => 'Say OK']]]);
            $ok($r->ok(), 'Claude test call ('.config('sales.claude_model').'): '.($r->ok() ? 'chala' : $r->status().' '.substr((string) $r->json('error.message'), 0, 120)));
        }
        $later(config('sales.google_client_id') && config('sales.google_client_secret'), 'Google OAuth client');
        foreach (GmailMailPort::allowlist() as $b) $later(Mailbox::where('email', $b)->whereNotNull('refresh_token')->exists(), "Mailbox $b juda");
        $ok(SenderBridge::enabled(), 'Cold sender address + token');
        $ok(Razorpay::ready(), 'Razorpay keys '.(Razorpay::ready() ? (Razorpay::isTest() ? '(TEST)' : '(LIVE)') : ''));
        $ok((bool) config('sales.razorpay_webhook_secret'), 'Razorpay webhook secret');
        return 0;
    }
}
