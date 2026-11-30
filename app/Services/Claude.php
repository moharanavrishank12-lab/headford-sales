<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Claude API - sirf likhne ke liye (audit, emails, proposal). Model: Opus (koi samjhauta nahi).
 * Brain + price list + playbook "cache" hote hain: wahi poora brain jaata hai, bas dohraya hissa sasta padta hai.
 */
class Claude
{
    public function callsToday(): int { return (int) Kv::get('claude_calls_'.now('Asia/Kolkata')->format('Ymd'), 0); }

    public function ask(string $staticSystem, string $user, string $label = 'write', int $maxTokens = 4000, array $tools = []): string
    {
        $key = config('sales.claude_key');
        if (! $key) {
            throw new ClaudeDown('Claude API key set nahi hai (.env CLAUDE_API_KEY)');
        }
        if ($this->callsToday() >= config('sales.claude_max_calls_per_day')) {
            throw new ClaudeDown('Daily Claude limit reached ('.config('sales.claude_max_calls_per_day').'). Kal tak intezaar.');
        }
        Kv::inc('claude_calls_'.now('Asia/Kolkata')->format('Ymd'));
        try { $r = Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->timeout(240)->retry(2, 5000, function ($e, $req) {
            return $e instanceof \Illuminate\Http\Client\ConnectionException || in_array(optional($e->response ?? null)->status(), [429, 500, 502, 503, 529], true);
        }, throw: false)->post('https://api.anthropic.com/v1/messages', [
            'model' => config('sales.claude_model'),
            'max_tokens' => $maxTokens,
            'system' => [['type' => 'text', 'text' => $staticSystem, 'cache_control' => ['type' => 'ephemeral']]],
            'messages' => [['role' => 'user', 'content' => $user]],
        ] + ($tools ? ['tools' => $tools] : []));
        } catch (\Illuminate\Http\Client\ConnectionException $e) { throw new ClaudeDown('Claude tak pahunch nahi: '.$e->getMessage()); }
        if (! $r->successful()) {
            $msg = $r->json('error.message') ?: substr($r->body(), 0, 200);
            // Credit khatam / key galat / limit / Anthropic down = poora system ruka, kisi lead ki galti nahi
            if (in_array($r->status(), [401, 402, 403, 429, 500, 502, 503, 504, 529], true) || preg_match('/credit balance|billing|overloaded|rate limit/i', (string) $msg)) {
                throw new ClaudeDown('Claude band: '.$r->status().' '.$msg);
            }
            throw new RuntimeException("Claude API $label: ".$r->status().' '.$msg);
        }
        $u = $r->json('usage') ?? [];
        Kv::set('claude_last_usage', json_encode($u));
        return trim(collect($r->json('content') ?? [])->where('type', 'text')->pluck('text')->implode(''));
    }

    public function askJson(string $staticSystem, string $user, string $label = 'write', array $tools = []): array
    {
        $raw = $this->ask($staticSystem, $user."\n\nReturn ONLY one JSON object. No markdown fences, no text before or after it.", $label, $tools ? 8000 : 4000, $tools);
        $s = strpos($raw, '{'); $e = strrpos($raw, '}');
        if ($s === false || $e === false) {
            throw new RuntimeException('Claude ne JSON nahi diya: '.substr($raw, 0, 200));
        }
        $j = json_decode(substr($raw, $s, $e - $s + 1), true);
        if (! is_array($j)) {
            throw new RuntimeException('Claude ka JSON kharab: '.substr($raw, 0, 200));
        }
        return $j;
    }
}
