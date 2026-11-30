<?php
require __DIR__.'/boot.php';
use App\Services\GmailMailPort; use Illuminate\Support\Facades\Http;
// nakli service account (asli jaisi key)
$k = openssl_pkey_new(['private_key_bits' => 2048]); openssl_pkey_export($k, $pem);
$f = sys_get_temp_dir().'/sa-test-'.getmypid().'.json';
file_put_contents($f, json_encode(['client_email' => 'sender@proj.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token']));
config(['sales.google_sa_json' => $f, 'sales.mode' => 'live', 'sales.alerts_mailbox' => 'jiten@headfordcommerce.com']);
$subs = [];
Http::fake(function ($req) use (&$subs, $k) {
    if (str_contains($req->url(), 'oauth2.googleapis.com/token')) {
        [$h, $c, $s] = explode('.', $req['assertion']); $claim = json_decode(base64_decode(strtr($c, '-_', '+/')), true);
        $valid = openssl_verify("$h.$c", base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4)), openssl_pkey_get_details($k)['key'], OPENSSL_ALGO_SHA256) === 1;
        $subs[] = $claim['sub'];
        if ($claim['sub'] === 'vijay@headfordtechnology.biz') return Http::response(['error' => 'unauthorized_client'], 401);
        return $valid ? Http::response(['access_token' => 'tok-'.$claim['sub']]) : Http::response(['error' => 'bad sig'], 400);
    }
    return Http::response(['messages' => []]);
});
$g = new GmailMailPort();
ok($g->token('mark@headfordtechnology.biz') === 'tok-mark@headfordtechnology.biz', 'service account se Mark ka token (sahi signature, sub = Mark)');
ok($g->token('jiten@headfordcommerce.com') === 'tok-jiten@headfordcommerce.com', 'alerts mailbox (headfordcommerce.com) ka token');
try { $g->token('vijay@headfordtechnology.biz'); ok(false, 'permission na ho to error'); } catch (Throwable $e) { ok(str_contains($e->getMessage(), 'Admin console'), 'permission na ho to saaf error: Admin console'); }
ok(App\Models\Mailbox::where('email', 'vijay@headfordtechnology.biz')->whereNotNull('last_error')->exists(), 'error dashboard ke liye record');
try { $g->token('someone@headfordtechnology.biz'); ok(false, 'allowlist'); } catch (Throwable $e) { ok(str_contains($e->getMessage(), 'allowlist'), 'list se bahar ka mailbox: mana (service account hone par bhi)'); }
ok(! in_array('someone@headfordtechnology.biz', $subs, true), 'bahar wale mailbox ke liye Google se token maanga hi nahi');
@unlink($f);
done();
