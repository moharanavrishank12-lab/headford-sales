<?php
require __DIR__.'/boot.php';
use Illuminate\Http\Request;
use App\Models\Lead;
fakeWorld();
config(['sales.ai_approval' => false]);
$cookies = [];
function hit($m, $uri, $data = []) {
    global $cookies;
    $req = Request::create($uri, $m, $data, $cookies);
    if ($m === 'POST') { $req->setLaravelSession(app('session')->driver()); }
    $res = app()->handle($req);
    foreach ($res->headers->getCookies() as $c) $cookies[$c->getName()] = $c->getValue();
    return $res;
}
// CSRF band (test ke liye) - asli server par chalu rehta hai
app()->instance(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, new class { public function handle($r, $n) { return $n($r); } });

echo "1. Bina login sab band\n";
ok(hit('GET', '/')->isRedirect(), '/ -> login');
ok(hit('GET', '/lead/1')->isRedirect(), 'lead page -> login');
ok(hit('GET', '/login')->getStatusCode() === 200, 'login page khulta hai');
echo "2. Galat password 5 baar -> lock\n";
for ($i = 0; $i < 5; $i++) hit('POST', '/login', ['password' => 'wrong-password']);
hit('POST', '/login', ['password' => 'correct-horse-9']);
ok(hit('GET', '/')->isRedirect(), '5 galat ke baad sahi password bhi 15 min tak nahi');
app('cache')->flush(); $cookies = [];
hit('POST', '/login', ['password' => 'correct-horse-9']);
$h = hit('GET', '/');
ok($h->getStatusCode() === 200 && str_contains($h->getContent(), 'TEST MODE'), 'sahi password -> dashboard (TEST MODE dikhta)');
echo "3. Pages\n";
hit('POST', '/test-lead', ['to' => 'vijay', 'from' => 'owner@buffalojackson.com', 'name' => 'Chris', 'subject' => 'Re: q', 'body' => 'What did you find on our site?']);
ok(\App\Models\TestMail::where('to', 'vijay.test@headford.local')->exists(), 'rehearsal email nakli inbox mein');
hit('POST', '/check');
$l = Lead::first();
ok($l && hit('GET', "/lead/{$l->id}")->getStatusCode() === 200, 'lead page khulta');
ok(hit('GET', '/mailboxes')->getStatusCode() === 200, 'mailboxes page');
ok(hit('GET', '/test-inbox')->getStatusCode() === 200, 'test inbox page');
$d = $l->drafts()->first();
if ($d) { hit('POST', "/draft/{$d->id}/approve"); ok($d->fresh()->status === 'approved', 'approve button kaam karta'); }
ok(! str_contains(hit('GET', '/')->getContent(), 'sk-ant'), 'dashboard par koi key nahi dikhti');
echo "4. Dimaag page\n";
$ls = \App\Models\Lesson::create(['topic' => 'closing', 'text' => 'Ask which week they want to start after summarizing the two fixes.', 'source' => 'study', 'status' => 'proposed']);
ok(hit('GET', '/brain')->getStatusCode() === 200 && str_contains(hit('GET', '/brain')->getContent(), 'which week'), 'Dimaag page khulta, sabak dikhta');
hit('POST', "/lesson/{$ls->id}/approve");
ok($ls->fresh()->status === 'active', 'OK button se sabak chalu');
hit('POST', '/brain/add', ['topic' => 'rapport', 'text' => 'Mention one specific product of theirs by name in the first line.']);
ok(\App\Models\Lesson::where('source', 'owner')->where('status', 'active')->exists(), 'aapka apna sabak seedha chalu');
done();
