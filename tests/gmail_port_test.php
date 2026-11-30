<?php
require __DIR__.'/boot.php';
use App\Services\GmailMailPort; use Illuminate\Support\Facades\Http;
// Asli Gmail jaisa jawab (Gmail API format) - parse sahi ho
$k = openssl_pkey_new(['private_key_bits' => 2048]); openssl_pkey_export($k, $pem);
$f = sys_get_temp_dir().'/sa-p-'.getmypid().'.json'; file_put_contents($f, json_encode(['client_email' => 's@p.iam.gserviceaccount.com', 'private_key' => $pem]));
config(['sales.google_sa_json' => $f, 'sales.mode' => 'live']);
$b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$msg = ['id' => 'm1', 'threadId' => 'T1', 'internalDate' => (string) (now()->subHour()->getTimestamp() * 1000), 'payload' => ['mimeType' => 'multipart/mixed', 'headers' => [
    ['name' => 'From', 'value' => '"Smith, Chris" <Chris@Shop.com>'], ['name' => 'To', 'value' => '"Woods, Mark" <mark@headfordtechnology.biz>'], ['name' => 'Cc', 'value' => 'vijay@headfordtechnology.biz'],
    ['name' => 'Subject', 'value' => 'Re: your store'], ['name' => 'Message-Id', 'value' => '<abc@shop.com>'], ['name' => 'Auto-Submitted', 'value' => 'no']],
    'parts' => [['mimeType' => 'multipart/alternative', 'parts' => [['mimeType' => 'text/plain', 'body' => ['data' => $b64("How much?\n\nOn Mon Mark wrote:\n> hi")]], ['mimeType' => 'text/html', 'body' => ['data' => $b64('<p>How much?</p>')]]]],
        ['mimeType' => 'application/pdf', 'filename' => 'brief.pdf', 'body' => ['attachmentId' => 'a1']]]]];
$posts = 0; $queries = []; $gmailDown = false;
Http::fake(function ($req) use ($msg, &$posts, &$queries, &$gmailDown) {
    $u = $req->url();
    if (str_contains($u, 'oauth2.googleapis.com')) return Http::response(['access_token' => 'tok']);
    if (str_contains($u, '/messages/send')) { $posts++; return $gmailDown ? Http::response(['error' => 'x'], 500) : Http::response(['id' => 's1', 'threadId' => 'T1']); }
    if (str_contains($u, '/threads/T1')) return Http::response(['messages' => [$msg, $msg + ['id' => 'm0']]]);
    if (str_contains($u, '/messages/m1')) return Http::response($msg);
    if (str_contains($u, '/messages')) { parse_str((string) parse_url($u, PHP_URL_QUERY), $q); $queries[] = $q['q'] ?? ''; return Http::response(['messages' => [['id' => 'm1', 'threadId' => 'T1']]]); }
    return Http::response([], 404);
});
$g = new GmailMailPort();
$m = $g->get('mark@headfordtechnology.biz', 'm1');
ok($m['from'] === 'chris@shop.com' && $m['fromName'] === 'Smith, Chris', 'From: naam mein comma ho tab bhi sahi email/naam');
ok(in_array('mark@headfordtechnology.biz', $m['to'], true) && in_array('vijay@headfordtechnology.biz', $m['to'], true), 'To + Cc dono pakde');
ok(str_starts_with($m['text'], 'How much?') && $m['attachments'] === 1 && $m['messageId'] === '<abc@shop.com>', 'text, attachment, Message-Id sahi');
ok($m['date'] instanceof \Carbon\Carbon && $m['date']->lt(now()), 'date sahi');
ok(count($g->thread('mark@headfordtechnology.biz', 'T1')) === 2, 'thread padhi');
$g->list('mark@headfordtechnology.biz', 'inbox', 7);
ok(! str_contains($queries[0], 'in:inbox') && str_contains($queries[0], '-from:me'), 'archive kiye mail bhi milte (sirf inbox nahi)');
$r = $g->send('mark@headfordtechnology.biz', ['fromName' => 'Mark Woods', 'to' => 'chris@shop.com', 'subject' => 'Re: x', 'text' => 't', 'html' => '<p>t</p>', 'threadId' => 'T1']);
ok($posts === 1 && $r['id'] === 's1', 'email ek baar gaya');
// Gmail ne bhejte waqt 500 diya: dobara NAHI bheja (double email ka khatra)
$gmailDown = true; $posts = 0;
try { $g->send('mark@headfordtechnology.biz', ['fromName' => 'Mark', 'to' => 'c@shop.com', 'subject' => 's', 'text' => 't', 'html' => 'h']); } catch (Throwable $e) {}
ok($posts === 1, 'bhejne mein error: dobara automatic nahi bheja (system agle check par saavdhani se dekhega)');
@unlink($f);
done();
