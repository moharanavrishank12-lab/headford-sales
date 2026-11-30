<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Razorpay Payment Links (card, USD) + webhook signature check */
class Razorpay
{
    public static function ready(): bool { return (bool) (config('sales.razorpay_key_id') && config('sales.razorpay_key_secret')); }
    public static function isTest(): bool { return str_starts_with((string) config('sales.razorpay_key_id'), 'rzp_test_'); }

    private function api(string $method, string $path, ?array $body = null): array
    {
        if (! self::ready()) throw new RuntimeException('Razorpay keys set nahi hain');
        $req = Http::withBasicAuth(config('sales.razorpay_key_id'), config('sales.razorpay_key_secret'))->timeout(20);
        $r = $method === 'GET' ? $req->get('https://api.razorpay.com/v1'.$path) : $req->post('https://api.razorpay.com/v1'.$path, $body);
        if (! $r->successful()) throw new RuntimeException('Razorpay '.$r->status().': '.($r->json('error.description') ?? substr($r->body(), 0, 200)));
        return $r->json();
    }

    public function createLink(float $usd, string $description, int $leadId, ?string $name, string $email): array
    {
        if (! ($usd > 0)) throw new RuntimeException('Invalid amount');
        return $this->api('POST', '/payment_links', [
            'amount' => (int) round($usd * 100), 'currency' => config('sales.currency'), 'accept_partial' => false,
            'description' => mb_substr($description, 0, 2048), 'reference_id' => "HF-$leadId-".time(),
            'customer' => array_filter(['name' => $name, 'email' => $email]),
            'notify' => ['sms' => false, 'email' => false], 'reminder_enable' => false,
            'expire_by' => time() + 14 * 86400, 'notes' => ['lead_id' => (string) $leadId],
        ]);
    }

    public function getLink(string $id): array { return $this->api('GET', "/payment_links/$id"); }

    /** Nakli "paid" sandesh se bachaav: sirf sahi signature wala webhook maana jayega */
    public static function validWebhook(string $raw, ?string $sig): bool
    {
        $secret = (string) config('sales.razorpay_webhook_secret');
        return $secret !== '' && $sig && hash_equals(hash_hmac('sha256', $raw, $secret), $sig);
    }
}
