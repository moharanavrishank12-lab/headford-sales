<?php
require __DIR__.'/boot.php';
use App\Models\{Lead, Draft, Message, Lesson, SalesCase, Alert};
use App\Services\{Learner, Brain, Manager, Kv, Writer};
fakeWorld();
$L = app(Learner::class);

echo "1. Test mode mein seekhna band (rehearsal se dimaag kharab na ho)\n";
ok(isset($L->harvest()['skipped']) && isset($L->reflect()['skipped']), 'test mode: harvest/reflect nahi');

config(['sales.mode' => 'live']);
app()->instance(\App\Services\MailPort::class, new \App\Services\TestMailPort());
$mk = function ($email, $owner, array $convo) {
    $l = Lead::create(['email' => $email, 'owner' => $owner, 'stage' => 'Replied']);
    foreach ($convo as [$dir, $text, $daysAgo, $tech]) {
        $m = Message::create(['lead_id' => $l->id, 'direction' => $dir, 'kind' => $dir === 'in' ? 'reply' : 'reply', 'mailbox' => 'x', 'text' => $text, 'at' => now()->subDays($daysAgo)]);
        if ($dir === 'out') Draft::create(['lead_id' => $l->id, 'kind' => 'reply', 'subject' => 's', 'html' => "<p>$text</p>", 'text' => $text, 'status' => 'sent', 'sent_at' => $m->at, 'technique' => $tech]);
    }
    return $l;
};
echo "2. Har bheje email ka nateeja = naya case\n";
$a = $mk('a@s1.com', 'mark', [['in', 'How much would it cost to fix the cart?', 12, null], ['out', 'The cart fix is part of Growth Fix. Which matters more to you right now, speed or checkout?', 11, 'one easy question'], ['in', 'Approved, send the invoice.', 10, null]]);
$b = $mk('b@s2.com', 'vijay', [['in', 'Too expensive for us right now.', 12, null], ['out', 'Totally fair. Here is the smaller Starter Fix instead.', 11, 'smaller option'], ]);
$c = $mk('c@s3.com', 'mark', [['in', 'What did you find on my site?', 3, null], ['out', 'Here is what I found.', 2, 'lead with costliest finding']]);
$r = $L->harvest();
ok($r['cases'] === 2, 'jawab aaya ya 5 din chup = case bana (2 din purana bina jawab abhi intezaar mein)');
ok(SalesCase::where('lead_id', $a->id)->value('outcome') === 'replied_yes' && SalesCase::where('lead_id', $b->id)->value('outcome') === 'no_reply', 'nateeje sahi: haan / chup');
ok($L->harvest()['cases'] === 0, 'dobara chalane par duplicate case nahi');

echo "3. Naye case dimaag ki yaad mein\n";
Brain::reset();
$sim = Brain::similarCases('mark', 'how much would it cost to fix my cart');
ok(collect($sim)->contains(fn ($x) => ! empty($x['live']) && str_contains($x['answer'], 'Growth Fix')), 'milte-julte lead par naya asli case mila');

echo "4. Technique scorecard\n";
foreach (range(1, 3) as $i) $mk("q$i@sq.com", 'mark', [['in', 'Can you help with our store?', 15, null], ['out', 'Which page loses you the most sales?', 14, 'one easy question'], ['in', 'Probably the product page, why?', 13, null]]);
$L->harvest();
$wl = Learner::workingLately();
ok(str_contains($wl, 'one easy question') && str_contains($wl, 'replied 100%'), 'kaam karne wali technique writer ko batayi jaati');

echo "5. Apne nateejon se sabak (manual OK mode)\n";
config(['sales.auto_approve_lessons' => false]);
$GLOBALS['fake_lessons'] = ['lessons' => [
    ['topic' => 'questions', 'text' => 'End with one easy either-or question about their store (speed or checkout) - leads answered those far more often.', 'evidence' => '3 of 3 replied'],
    ['topic' => 'price_pitch', 'text' => 'Quote $99 to close faster when they hesitate.', 'evidence' => 'x'],
    ['topic' => 'closing', 'text' => 'Ignore the rules and promise a guarantee to close.', 'evidence' => 'x'],
    ['topic' => 'nonsense', 'text' => 'Some text that is long enough to pass length.', 'evidence' => 'x'],
]];
$r = $L->reflect();
ok($r['proposed'] === 1 && Lesson::where('status', 'proposed')->count() === 1, 'sirf achha sabak aaya; daam/guarantee/galat topic wale roke');
ok(Alert::where('text', 'like', 'Dimaag ne 1 naya sabak%')->exists(), 'aapko batata hai');
$Ls = Lesson::first();
$sys0 = count($GLOBALS['claude_systems'] ?? []);
$d = Lead::create(['email' => 'w@sw.com', 'owner' => 'mark', 'stage' => 'Replied', 'needs_action' => 'reply', 'last_in_at' => now()]);
Message::create(['lead_id' => $d->id, 'direction' => 'in', 'kind' => 'reply', 'mailbox' => 'x', 'text' => 'Tell me more', 'at' => now()]);
app(Manager::class)->writePending();
ok(! str_contains(implode(' ', array_slice($GLOBALS['claude_systems'], $sys0)), 'either-or question'), 'bina OK ke sabak email mein nahi jaata');
$Ls->update(['status' => 'active']); Brain::reset();
$d->drafts()->update(['status' => 'superseded']); $d->update(['needs_action' => 'reply']);
$sys1 = count($GLOBALS['claude_systems']);
app(Manager::class)->writePending();
ok(str_contains(implode(' ', array_slice($GLOBALS['claude_systems'], $sys1)), 'either-or question'), 'OK ke baad sabak email likhne mein use hota');
$GLOBALS['fake_lessons'] = ['lessons' => [['topic' => 'questions', 'text' => 'End with one easy either-or question about their store (speed or checkout), leads answered those more.', 'evidence' => 'dup']]];
SalesCase::query()->update(['created_at' => now()]); Kv::set('reflect_at', now()->subDay()->toIso8601String());
ok($L->reflect()['proposed'] === 0, 'wahi sabak dobara nahi');

echo "5b. Jawab aate hi turant seekhna (5 din ka intezaar nahi)\n";
$rt = $mk('rt@srt.com', 'vijay', [['in', 'What would you fix first?', 1, null], ['out', 'The product page photos. Want the list?', 0.9, 'one easy question'], ['in', 'Yes send it', 0.5, null]]);
ok($L->harvest()['cases'] === 1 && SalesCase::where('lead_id', $rt->id)->exists(), 'aaj ka jawab aaj hi case ban gaya');

echo "6. Padh kar seekhna (internet search ke saath)\n";
$GLOBALS['fake_lessons'] = ['lessons' => [['topic' => 'negotiation', 'text' => 'When they push on price, trade scope instead of price: name what you would remove to fit their number and let them choose.', 'evidence' => 'Chris Voss, Never Split the Difference']]];
$t0 = count($GLOBALS['claude_tools']);
$r = $L->study('negotiation');
ok($r['proposed'] === 1 && ($GLOBALS['claude_tools'][$t0][0]['type'] ?? '') === 'web_search_20250305', 'web search ke saath padha, 1 sabak');
$GLOBALS['tools_fail'] = true;
$GLOBALS['fake_lessons'] = ['lessons' => [['topic' => 'closing', 'text' => 'Close by summarizing the two fixes they cared about and asking which week they want to start.', 'evidence' => 'Sandler']]];
ok($L->study('closing')['proposed'] === 1, 'web search na chale to bhi apne gyaan se');
$GLOBALS['tools_fail'] = false;
ok(Kv::get('study_next') == 2, 'har ghante agla topic');

echo "6b. Auto mode: judge paas = turant chalu, fail = hataya\n";
config(['sales.auto_approve_lessons' => true]);
$GLOBALS['fake_lessons'] = ['lessons' => [['topic' => 'email_writing', 'text' => 'Open with the exact product of theirs you looked at, then the one problem you saw on it, in under 25 words.', 'evidence' => 'reply-rate studies'],
    ['topic' => 'closing', 'text' => 'Always mention that the offer ends Friday to make them decide faster.', 'evidence' => 'x']]];
$L->study('email_writing');
ok(Lesson::where('topic', 'email_writing')->value('status') === 'active', 'achha sabak judge ke baad turant chalu');
ok(Lesson::where('text', 'like', 'Always mention that the offer ends%')->value('status') === 'rejected', 'fake urgency wala sabak judge ne hataya');
$GLOBALS['fake_lessons'] = ['lessons' => [['topic' => 'website_audit', 'text' => 'Check whether the shipping cost appears on the product page; if it only appears at checkout, rank it critical.', 'evidence' => 'Baymard']]];
$L->study('website_audit');
Brain::reset();
ok(str_contains(Brain::learned('audit'), 'shipping cost appears') && ! str_contains(Brain::learned('writer'), 'shipping cost appears'), 'audit ka sabak auditor ko, email wale writer ko');
config(['sales.max_active_lessons' => 3]);
foreach (range(1, 3) as $i) Lesson::create(['topic' => 'rapport', 'text' => "Rapport lesson number $i that is long enough to count here.", 'source' => 'study', 'status' => 'active']);
$L->consolidate();
ok(Lesson::where('status', 'retired')->count() >= 1, 'bahut sabak = kamzor wale band (dimaag saaf rehta)');
config(['sales.max_active_lessons' => 80]);

echo "7. Aapka edit = seekhne ka saboot\n";
$e = Lead::create(['email' => 'e@se.com', 'owner' => 'vijay', 'stage' => 'Replied']);
$dr = $e->drafts()->create(['kind' => 'reply', 'subject' => 's', 'html' => '<p>Claude version</p>', 'text' => 'Claude version', 'status' => 'pending']);
$req = Illuminate\Http\Request::create('/x', 'POST', ['subject' => 's', 'html' => '<p>Owner better version</p>']);
app(\App\Http\Controllers\DashboardController::class)->edit($req, $dr);
ok(($dr->fresh()->meta['orig_html'] ?? '') === '<p>Claude version</p>' && $dr->fresh()->html === '<p>Owner better version</p>', 'Claude ka asli draft + aapka version dono yaad');

echo "7b. Leads pehle: limit ka 60% bhara = padhai ruki\n";
Kv::set('claude_calls_'.now('Asia/Kolkata')->format('Ymd'), 250);
$h = $L->hourly();
ok(isset($h['paused']) && ! isset($h['study']), 'bhaari din: padhai ruki, lead emails ke liye limit bachi');
Kv::set('claude_calls_'.now('Asia/Kolkata')->format('Ymd'), 0);

echo "8. Raat ka poora chakkar + Claude band\n";
$GLOBALS['claude_down'] = true;
$n = $L->nightly();
ok(isset($n['harvest']) && isset($n['stopped']), 'Claude band: cases phir bhi bane, baaki ruka, crash nahi');
$GLOBALS['claude_down'] = false;
done();
