<?php

namespace App\Services;

use App\Models\Mailbox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Live mode: asli Gmail. Pehle sender wali service account (domain-wide delegation), warna har mailbox ka OAuth "Allow".
 * Sirf allowlist wale mailbox (Mark, Vijay, alerts) - koi aur mailbox chhua hi nahi ja sakta.
 */
class GmailMailPort implements MailPort
{
    const BASE = 'https://gmail.googleapis.com/gmail/v1/users/me';
    const SCOPES = 'openid email https://www.googleapis.com/auth/gmail.readonly https://www.googleapis.com/auth/gmail.send';

    public static function allowlist(): array
    {
        $l = array_map(fn ($c) => strtolower($c['email']), config('sales.consultants'));
        $l[] = strtolower(config('sales.alerts_mailbox'));
        return array_values(array_unique($l));
    }

    public function token(string $mailbox): string
    {
        $mailbox = strtolower($mailbox);
        if (! in_array($mailbox, self::allowlist(), true)) {
            throw new RuntimeException("$mailbox allowlist mein nahi hai - access mana");
        }
        return Cache::remember('gtok:'.$mailbox, 3000, function () use ($mailbox) {
            if ($sa = self::serviceAccount()) return self::delegatedToken($sa, $mailbox);
            $mb = Mailbox::where('email', $mailbox)->first();
            if (! $mb || ! $mb->refresh_token) {
                throw new RuntimeException("$mailbox abhi jude nahi (dashboard > Mailboxes > Connect)");
            }
            $r = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('sales.google_client_id'), 'client_secret' => config('sales.google_client_secret'),
                'refresh_token' => $mb->refresh_token, 'grant_type' => 'refresh_token',
            ]);
            if (! $r->ok()) {
                $mb->update(['last_error' => 'token: '.substr($r->body(), 0, 300)]);
                throw new RuntimeException("$mailbox ki Google permission kaam nahi kar rahi (dobara Connect karo): ".substr($r->body(), 0, 150));
            }
            return $r->json('access_token');
        });
    }

    /** Sales Manager ki apni Google service account (Sales ki APNI chaabi, domain-wide delegation: sirf gmail.readonly + gmail.send). Ho to OAuth "Connect" ki zarurat nahi. Code sirf padhta aur bhejta hai. */
    public static function serviceAccount(): ?array
    {
        $f = config('sales.google_sa_json');
        if (! $f || ! is_readable($f)) return null;
        $j = json_decode((string) file_get_contents($f), true);
        return is_array($j) && ! empty($j['private_key']) && ! empty($j['client_email']) ? $j : null;
    }

    private static function delegatedToken(array $sa, string $mailbox): string
    {
        $b64 = fn ($x) => rtrim(strtr(base64_encode($x), '+/', '-_'), '=');
        $now = time();
        $head = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = $b64(json_encode(['iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/gmail.readonly https://www.googleapis.com/auth/gmail.send',
            'aud' => $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600, 'sub' => $mailbox]));
        if (! openssl_sign("$head.$claim", $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) throw new RuntimeException('Service account key se sign nahi hua');
        $r = Http::asForm()->timeout(30)->post($sa['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => "$head.$claim.".$b64($sig)]);
        if (! $r->ok()) {
            Mailbox::updateOrCreate(['email' => $mailbox], ['last_error' => 'delegation: '.substr($r->body(), 0, 300)]);
            throw new RuntimeException("$mailbox: Google ne access nahi diya. Us domain ke Admin console mein service account ko Gmail ki permission do. (".substr($r->body(), 0, 150).')');
        }
        Mailbox::where('email', $mailbox)->whereNotNull('last_error')->update(['last_error' => null]);
        return $r->json('access_token');
    }

    private function api(string $mailbox, string $method, string $path, array $q = [], ?array $body = null): array
    {
        // Padhne (GET) mein dobara koshish theek; bhejne (POST) mein nahi - timeout ke baad dobara bhejne se lead ko do email ja sakte the
        $req = Http::withToken($this->token($mailbox))->timeout(40);
        if ($method === 'GET') $req = $req->retry(2, 2000, throw: false);
        $r = $method === 'GET' ? $req->get(self::BASE.$path, $q) : $req->post(self::BASE.$path, $body ?? []);
        if (! $r->successful()) {
            throw new RuntimeException("Gmail $method $path ($mailbox): ".$r->status().' '.substr($r->body(), 0, 200));
        }
        return $r->json() ?? [];
    }

    public function list(string $mailbox, string $folder, int $days = 3, int $max = 100): array
    {
        // inbox: Mark ne padh ke archive kar diya ho tab bhi mile (sirf inbox nahi, saare aaye hue mail; spam/trash Gmail khud chhodta hai)
        $q = ['sent' => 'in:sent', 'spam' => 'in:spam'][$folder] ?? '-from:me -in:sent -in:drafts -in:chats';
        $q .= " newer_than:{$days}d";
        $out = []; $page = null;
        do {
            $r = $this->api($mailbox, 'GET', '/messages', array_filter(['q' => $q, 'maxResults' => min(100, $max), 'pageToken' => $page]));
            foreach ($r['messages'] ?? [] as $m) { $out[] = ['id' => $m['id'], 'threadId' => $m['threadId'] ?? null]; }
            $page = $r['nextPageToken'] ?? null;
        } while ($page && count($out) < $max);
        return $out;
    }

    public static function header(array $msg, string $name): ?string
    {
        foreach ($msg['payload']['headers'] ?? [] as $h) {
            if (strcasecmp($h['name'], $name) === 0) return $h['value'];
        }
        return null;
    }

    private static function parts(array $p, array &$acc): void
    {
        $mime = $p['mimeType'] ?? '';
        if (! empty($p['filename'])) { $acc['att']++; }
        elseif ($mime === 'text/plain' && isset($p['body']['data'])) { $acc['text'] .= base64_decode(strtr($p['body']['data'], '-_', '+/')); }
        elseif ($mime === 'text/html' && isset($p['body']['data'])) { $acc['html'] .= base64_decode(strtr($p['body']['data'], '-_', '+/')); }
        foreach ($p['parts'] ?? [] as $c) { self::parts($c, $acc); }
    }

    public function get(string $mailbox, string $id): array
    {
        return self::normalize($this->api($mailbox, 'GET', "/messages/$id", ['format' => 'full']));
    }

    public function findSent(string $mailbox, string $messageId): ?array
    {
        $r = $this->api($mailbox, 'GET', '/messages', ['q' => 'in:sent rfc822msgid:'.trim($messageId, '<>'), 'maxResults' => 1]);
        $m = $r['messages'][0] ?? null;
        return $m ? ['id' => $m['id'], 'threadId' => $m['threadId'] ?? null] : null;
    }

    public function thread(string $mailbox, string $threadId): array
    {
        $t = $this->api($mailbox, 'GET', "/threads/$threadId", ['format' => 'full']);
        return array_map(fn ($m) => self::normalize($m), $t['messages'] ?? []);
    }

    private static function addr(string $s): string
    {
        return strtolower(preg_match('/<([^>]+)>/', $s, $x) ? $x[1] : trim($s, " \t\"'"));
    }

    private static function normalize(array $m): array
    {
        $acc = ['text' => '', 'html' => '', 'att' => 0];
        self::parts($m['payload'] ?? [], $acc);
        $from = (string) self::header($m, 'From');
        $fromEmail = self::addr($from);
        $fromName = trim(preg_replace('/<[^>]+>/', '', $from), " \"'");
        // To + Cc, naam mein comma ho tab bhi sahi (sirf email address nikalo)
        preg_match_all('/[A-Za-z0-9._%+\'-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', (string) self::header($m, 'To').','.(string) self::header($m, 'Cc'), $tm);
        $to = array_values(array_unique(array_map('strtolower', $tm[0])));
        return ['id' => $m['id'], 'threadId' => $m['threadId'] ?? null, 'from' => $fromEmail, 'fromName' => $fromName, 'to' => $to,
            'subject' => (string) self::header($m, 'Subject'), 'text' => $acc['text'] ?: Text::htmlToText($acc['html']), 'html' => $acc['html'],
            'messageId' => (string) self::header($m, 'Message-ID'), 'inReplyTo' => self::header($m, 'In-Reply-To'),
            'autoSubmitted' => (string) self::header($m, 'Auto-Submitted'), 'listUnsubscribe' => (string) self::header($m, 'List-Unsubscribe'),
            'precedence' => (string) self::header($m, 'Precedence'), 'attachments' => $acc['att'],
            'date' => isset($m['internalDate']) ? \Carbon\Carbon::createFromTimestampMs((int) $m['internalDate']) : now()];
    }

    public function send(string $mailbox, array $m): array
    {
        $msgid = $m['messageId'] ?? Mime::msgId($mailbox);
        $raw = Mime::build(array_merge($m, ['from' => $mailbox, 'messageId' => $msgid]));
        $body = ['raw' => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=')];
        if (! empty($m['threadId'])) { $body['threadId'] = $m['threadId']; }
        $r = $this->api($mailbox, 'POST', '/messages/send', [], $body);
        return ['id' => $r['id'], 'threadId' => $r['threadId'] ?? null, 'messageId' => $msgid];
    }
}
