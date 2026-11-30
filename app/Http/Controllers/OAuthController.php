<?php

namespace App\Http\Controllers;

use App\Models\Mailbox;
use App\Services\GmailMailPort;
use App\Services\Note;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Har mailbox ka "Allow": Mark, Vijay, alerts. Galat account se Allow kiya to mana. */
class OAuthController extends Controller
{
    public function start(Request $r)
    {
        $box = strtolower((string) $r->query('mailbox'));
        abort_unless(in_array($box, GmailMailPort::allowlist(), true), 403, 'Yeh mailbox list mein nahi');
        abort_unless(config('sales.google_client_id'), 400, 'GOOGLE_CLIENT_ID .env mein nahi');
        $state = Str::random(40);
        $r->session()->put('oauth_state', $state); $r->session()->put('oauth_box', $box);
        return redirect('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('sales.google_client_id'), 'redirect_uri' => url('/oauth/google/callback'), 'response_type' => 'code',
            'scope' => GmailMailPort::SCOPES, 'access_type' => 'offline', 'prompt' => 'consent', 'login_hint' => $box, 'state' => $state, 'hd' => explode('@', $box)[1],
        ]));
    }

    public function callback(Request $r)
    {
        $box = $r->session()->pull('oauth_box');
        if (! $box || ! hash_equals((string) $r->session()->pull('oauth_state'), (string) $r->query('state'))) {
            return redirect('/mailboxes')->with('msg', 'Connect fail: state match nahi (dobara try karo)');
        }
        $t = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'code' => $r->query('code'), 'client_id' => config('sales.google_client_id'), 'client_secret' => config('sales.google_client_secret'),
            'redirect_uri' => url('/oauth/google/callback'), 'grant_type' => 'authorization_code',
        ]);
        if (! $t->ok() || ! $t->json('refresh_token')) {
            return redirect('/mailboxes')->with('msg', 'Connect fail: '.substr($t->body(), 0, 150));
        }
        $parts = explode('.', (string) $t->json('id_token'));
        $claims = json_decode(base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true) ?: [];
        if (strtolower($claims['email'] ?? '') !== $box) {
            return redirect('/mailboxes')->with('msg', "Galat account se Allow kiya (".($claims['email'] ?? '?')."). $box se login karke dobara karo.");
        }
        Mailbox::updateOrCreate(['email' => $box], ['refresh_token' => $t->json('refresh_token'), 'connected_at' => now(), 'last_error' => null]);
        Cache::forget('gtok:'.$box);
        Note::lead(null, "$box jud gaya (Google Allow)");
        return redirect('/mailboxes')->with('msg', "$box jud gaya");
    }
}
