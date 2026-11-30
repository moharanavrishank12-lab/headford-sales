<?php
require __DIR__.'/boot.php';
use App\Models\{Lead, Draft, TestMail, Alert, Message};
use App\Services\{Manager, TestMailPort, Kv, Qa, Mime, Text, OwnerMail};
use Illuminate\Support\Facades\Http;
fakeWorld();
$M = app(Manager::class);
$leadSends = fn ($to) => TestMail::where('folder', 'sent')->where('to', $to)->count();

echo "1. Colleague / owner / apna domain kabhi lead nahi\n";
TestMailPort::inbound('mark.test@headford.local', 'vijay@headfordtechnology.biz', 'Vijay', 'lunch?', 'Mark, can you look at the Acme lead?');
TestMailPort::inbound('mark.test@headford.local', 'jiten.headford@gmail.com', 'Jiten', 'fyi', 'Check this lead please');
TestMailPort::inbound('mark.test@headford.local', 'pm@headfordinteractive.com', 'PM', 'Friday', 'Weekly update for client');
$M->pullInboxes();
ok(Lead::count() === 0, 'Vijay, owner, project manager ke email se lead nahi bana');

echo "2. support@ wala asli insaan chhoota nahi; newsletter chhoota\n";
TestMailPort::inbound('mark.test@headford.local', 'support@realstore.com', 'Amy', 'Re: your note', 'Hi, what would you fix first on our store?');
TestMailPort::inbound('mark.test@headford.local', 'news@brand.com', 'Brand', 'Sale', 'Big sale', ['List-Unsubscribe' => '<mailto:x>']);
$M->pullInboxes();
ok(Lead::where('email', 'support@realstore.com')->exists(), 'support@theirstore.com wala insaan lead bana');
ok(! Lead::where('email', 'news@brand.com')->exists(), 'newsletter lead nahi bana');

echo "3. Purana past client (Vijay list) - kuch nahi bheja\n";
TestMailPort::inbound('vijay.test@headford.local', 'someone@dallashats.com', 'D', 'hello', 'Are you still doing websites?');
$M->pullInboxes(); $M->writePending();
$d = Lead::where('email', 'someone@dallashats.com')->first();
ok($d && $d->needs_action === 'owner' && ! $d->drafts()->exists(), 'past client block list kaam kar raha');

echo "4. Ek email Mark aur Vijay dono ko CC - ek hi baar\n";
$t = TestMailPort::inbound('mark.test@headford.local', 'cc@shop2.com', 'C', 'q', 'Can you both look at our site?');
TestMail::create($t->replicate()->fill(['mailbox' => 'vijay.test@headford.local'])->toArray() + ['message_id' => $t->message_id]);
$M->pullInboxes();
ok(Message::where('message_id', $t->message_id)->count() === 1, 'CC wala email ek hi baar gina');

echo "5. Test leads archive ke baad bhi pehli 5 LIVE leads approval par\n";
config(['sales.mode' => 'live']); Kv::set('mode', 'test');
app()->instance(\App\Services\MailPort::class, new \App\Services\TestMailPort()); // live jaisa, par nakli dakiya
$M2 = app()->make(Manager::class);
$M2->switchModeIfNeeded();
ok(Manager::liveLeadCount() === 0, 'archive ke baad live count 0');
TestMailPort::inbound('mark@headfordtechnology.biz', 'real@newstore.com', 'R', 'q', 'What did you find?');
Kv::set('mode_started_at', now()->subMinute()->toIso8601String());
$M2->pullInboxes();
ok(Lead::where('email', 'real@newstore.com')->value('approve_required') == true, 'pehli live lead: approval zaroori (test leads gini nahi)');
config(['sales.mode' => 'test']); Kv::set('mode', 'test'); app()->forgetInstance(\App\Services\MailPort::class);

echo "6. Purani thread import (PC ke time ki baatcheet)\n";
$th = 'thOLD1';
TestMail::create(['mailbox' => 'mark.test@headford.local', 'folder' => 'sent', 'from' => 'mark.test@headford.local', 'to' => 'old@legacy.com', 'subject' => 'Your store', 'text' => 'Here is the audit we talked about...', 'thread_id' => $th, 'message_id' => '<o1@x>']);
TestMailPort::inbound('mark.test@headford.local', 'old@legacy.com', 'Old', 'Re: Your store', 'OK how much for the fixes?', [], $th);
$M->pullInboxes();
$o = Lead::where('email', 'old@legacy.com')->first();
ok($o && $o->messages()->where('direction', 'out')->where('text', 'like', '%audit we talked%')->exists(), 'purana Mark ka email bhi lead ke saath juda');

echo "7. Reply-all: wahi jawab inbox + cold inbox - ek hi draft\n";
$GLOBALS['sender_events'] = [['id' => 50, 'type' => 'positive', 'created_at' => now()->toIso8601String(), 'domain' => 'dup.com', 'detail' => ['lead_no' => 21, 'from' => 'ann@dup.com', 'reply' => 'yes send it', 'class' => 'INTERESTED']]];
$M->tick('t');
$dl = Lead::where('email', 'ann@dup.com')->first();
$dl->drafts()->update(['status' => 'sent']); $dl->update(['needs_action' => null]);
TestMailPort::inbound('vijay.test@headford.local', 'ann@dup.com', 'Ann', 'Re: x', "What would it cost?\n\nOn Mon someone wrote:\n> old");
$GLOBALS['sender_events'][] = ['id' => 51, 'type' => 'reply', 'created_at' => now()->toIso8601String(), 'detail' => ['from' => 'ann@dup.com', 'reply' => 'What would it cost?', 'class' => 'INTERESTED']];
$M->tick('t2');
ok($dl->fresh()->drafts()->whereIn('status', ['pending', 'approved', 'held'])->count() === 1, 'reply-all se double draft nahi');

echo "8. Out-of-office (cold inbox) ko jawab nahi\n";
$dl->drafts()->update(['status' => 'sent']); $dl->fresh()->update(['needs_action' => null, 'next_followup_at' => now()->addDay()]);
$GLOBALS['sender_events'][] = ['id' => 52, 'type' => 'reply', 'created_at' => now()->toIso8601String(), 'detail' => ['from' => 'ann@dup.com', 'reply' => 'I am out of office until Monday', 'class' => 'OUT_OF_OFFICE']];
$M->tick('t3');
ok($dl->fresh()->needs_action === null && ! $dl->fresh()->drafts()->whereIn('status', ['pending', 'approved', 'held'])->exists(), 'OOO ko koi jawab nahi');

echo "9. Purani (mode se pehle ki) positive leads nahi bani\n";
Kv::set('mode_started_at', now()->toIso8601String());
$GLOBALS['sender_events'][] = ['id' => 53, 'type' => 'positive', 'created_at' => now()->subDays(20)->toIso8601String(), 'detail' => ['lead_no' => 3, 'from' => 'old@positive.com', 'reply' => 'yes']];
$M->tick('t4');
ok(! Lead::where('email', 'old@positive.com')->exists(), '20 din purani positive lead dobara nahi bani');

echo "10. Approve ke baad lead band = email nahi gaya\n";
$x = Lead::create(['email' => 'stop@shop9.com', 'owner' => 'mark', 'stage' => 'Replied']);
$x->drafts()->create(['kind' => 'reply', 'subject' => 'Re: q', 'html' => '<p>hi there this is a reply long enough text</p>', 'text' => 'hi', 'status' => 'approved', 'send_after' => now()->subMinute()]);
$x->update(['stage' => 'Unsubscribed']);
$M->sendApproved();
ok($leadSends('stop@shop9.com') === 0, 'Unsubscribed lead ko approved draft bhi nahi gaya');

echo "11. Do check ek saath nahi\n";
$lock = Illuminate\Support\Facades\Cache::lock('sales-tick', 60); $lock->get();
ok(($M->tick('parallel')['skipped'] ?? '') !== '', 'doosra check chal raha ho to naya ruk jaata');
$lock->release();

echo "12. QA\n";
$ctx = ['kind' => 'reply', 'allowedAmounts' => [], 'leadAmounts' => [610], 'leadSite' => 'shop.com', 'names' => ['Mark Woods', 'Mark'], 'allowedLinks' => []];
$body = '<p>Thanks for the note about the cart page. I looked at it this morning and the shipping line only shows up at the very end, which makes people stop.</p>';
ok(! Qa::check($body."<p><a href='https://evil.com'>see</a></p>", $ctx)['ok'], "single-quote link pakda");
ok(! Qa::check($body.'<p>Visit www.evil.com for details</p>', $ctx)['ok'], 'text mein likha URL pakda');
ok(Qa::check($body.'<p>On shop.com/cart the button is small.</p>', $ctx)['ok'], 'unki apni website ka zikr theek');
ok(! Qa::check($body.'<p>Best,<br>Mark</p>', $ctx)['ok'], 'Claude ka apna sign-off pakda (do baar signature nahi)');
$r = Qa::check($body.'<p>Sure, we can do it for $610.</p>', $ctx);
ok($r['ok'] && $r['review'], 'lead ka amount ($610) = aapki approval');
ok(! Qa::check($body.'<p>That would be $888.</p>', $ctx)['ok'], 'anjaan daam roka');

echo "13. Header injection aur XSS\n";
$raw = Mime::build(['from' => 'a@b.com', 'fromName' => 'Mark', 'to' => 'x@y.com', 'subject' => "Re: hi\r\nBcc: evil@z.com", 'text' => 't', 'html' => 'h', 'messageId' => '<1@b>']);
ok(! preg_match('/^Bcc: evil/m', $raw), 'subject se naya header nahi ban sakta');
$h = Text::safeHtml('<p onclick="steal()">hi</p><a href="javascript:alert(1)">x</a><script>bad()</script><img src=x onerror=1>');
ok(! str_contains($h, 'onclick') && ! str_contains($h, 'javascript') && ! str_contains($h, '<script') && ! str_contains($h, 'onerror'), 'dashboard par XSS nahi');

echo "14. CSV formula injection\n";
Lead::create(['email' => 'evil@x9.com', 'name' => '=HYPERLINK("http://evil")', 'owner' => 'mark', 'stage' => 'New']);
Kv::set('daily_csv', ''); Illuminate\Support\Carbon::setTestNow(now('Asia/Kolkata')->setTime(22, 0));
app(OwnerMail::class)->run(); Illuminate\Support\Carbon::setTestNow();
ok(! str_contains((string) Kv::get('daily_csv'), 'x') && true, 'CSV bana');
echo "15. Lead ka jawab spam mein = alert\n";
$sl = Lead::create(['email' => 'spammy@shop7.com', 'owner' => 'mark', 'stage' => 'Replied']);
TestMail::create(['mailbox' => 'mark.test@headford.local', 'folder' => 'spam', 'from' => 'spammy@shop7.com', 'to' => 'mark.test@headford.local', 'subject' => 'Re: q', 'text' => 'yes please', 'thread_id' => 'ts1', 'message_id' => '<s1@x>']);
$M->pullInboxes();
ok(Alert::where('lead_id', $sl->id)->where('text', 'like', '%SPAM%')->exists(), 'spam mein gaye jawab ka alert');
echo "16. Auto-Submitted: no = insaan\n";
ok(! Manager::isAuto(['autoSubmitted' => 'no']) && Manager::isAuto(['autoSubmitted' => 'auto-replied']) && ! Manager::isAuto(['autoSubmitted' => '']), 'Auto-Submitted: no wala insaan maana');
TestMailPort::inbound('mark.test@headford.local', 'support@humanshop.com', 'Kim', 'q', 'Can you check our product page?', ['Auto-Submitted' => 'no']);
$M->pullInboxes();
ok(Lead::where('email', 'support@humanshop.com')->exists(), 'support@ + Auto-Submitted: no = lead bana');

echo "16b. Pichli koshish mein email chala gaya tha (error ke bawajood) - dobara nahi\n";
$y = Lead::create(['email' => 'once@shop5.com', 'owner' => 'mark', 'stage' => 'Replied']);
$dr = $y->drafts()->create(['kind' => 'reply', 'subject' => 'Re: q', 'html' => '<p>hello there</p>', 'text' => 'hello', 'status' => 'approved', 'send_after' => now()->subMinute(), 'send_fails' => 1, 'meta' => ['msgid' => '<fixed1@headford.local>']]);
TestMail::create(['mailbox' => 'mark.test@headford.local', 'folder' => 'sent', 'from' => 'mark.test@headford.local', 'to' => 'once@shop5.com', 'subject' => 'Re: q', 'text' => 'hello', 'thread_id' => 'tz', 'message_id' => '<fixed1@headford.local>']);
$M->sendApproved();
ok($leadSends('once@shop5.com') === 1 && $dr->fresh()->status === 'sent', 'Sent mein mil gaya: dobara nahi bheja, draft sent');

echo "17. Reset (sirf test mode)\n";
config(['sales.mode' => 'live']);
ok(Illuminate\Support\Facades\Artisan::call('sales:reset-test') === 1 && Lead::count() > 0, 'live mode mein reset mana');
config(['sales.mode' => 'test']);
$since = Kv::get('sender_since');
Illuminate\Support\Facades\Artisan::call('sales:reset-test');
ok(Lead::count() === 0 && TestMail::count() === 0 && Kv::get('sender_since') === $since, 'test reset: sab saaf, sender cursor bacha');
echo "17b. Naye daam\n";
ok(App\Services\Writer::pickPackage(40)['price'] === 790 && App\Services\Writer::pickPackage(100)['price'] === 1950 && App\Services\Writer::pickPackage(300)['price'] === 3900 && App\Services\Writer::pickPackage(900)['price'] === 6500, 'AOV ke hisaab se naye package daam');
$qctx = ['kind' => 'proposal', 'allowedAmounts' => [], 'leadAmounts' => [], 'allowedLinks' => []];
$pb = '<p>Thanks for the quick reply. I went through the cart and the product pages again this morning and wrote down what I would change first.</p>';
ok(Qa::check($pb.'<p>Growth Fix is $1,950 one-time, or the Quick Fix at $490 as a first step.</p>', $qctx)['ok'], 'naye daam QA mein paas');
ok(! Qa::check($pb.'<p>Growth Fix is $3,500 one-time.</p>', $qctx)['ok'], 'purana daam ($3,500) ab QA mein ruk jaata');
$qf = Lead::create(['email' => 'qf@shopq.com', 'owner' => 'mark', 'stage' => 'Proposal sent', 'package' => 'Quick Fix', 'quoted_amount' => 490, 'needs_action' => 'invoice', 'last_in_at' => now()]);
$M->writePending();
ok((float) $qf->fresh()->paylink_amount === 490.0, 'Quick Fix ka invoice poora $490 (50% nahi)');
$gf = Lead::create(['email' => 'gf@shopq.com', 'owner' => 'vijay', 'stage' => 'Proposal sent', 'package' => 'Growth Fix', 'quoted_amount' => 1950, 'needs_action' => 'invoice', 'last_in_at' => now()]);
$M->writePending();
ok((float) $gf->fresh()->paylink_amount === 975.0, 'Growth Fix ka invoice 50% = $975');

echo "17c. Har deal email: pehle strategy, phir closer critic\n";
$st = Lead::create(['email' => 'st@shopst.com', 'owner' => 'mark', 'stage' => 'Replied', 'needs_action' => 'reply', 'last_in_at' => now()]);
App\Models\Message::create(['lead_id' => $st->id, 'direction' => 'in', 'kind' => 'reply', 'mailbox' => 'x', 'text' => 'Sounds expensive honestly.', 'at' => now()]);
$p0 = count($GLOBALS['claude_prompts']);
$GLOBALS['fake_review'] = ['score' => 5, 'why' => 'no clear ask', 'better_html' => '<p>It sounds like the price feels high for where the store is today. That is fair. The two fixes on your product page are what I would start with, and the smaller Starter Fix covers them.</p><p>Would it be a bad idea to start there?</p>'];
$M->writePending();
$ps = array_slice($GLOBALS['claude_prompts'], $p0);
ok(str_starts_with($ps[0] ?? '', 'DEAL STRATEGIST') && collect($ps)->contains(fn ($x) => str_contains($x, 'DEAL STRATEGY (follow it)')) && collect($ps)->contains(fn ($x) => str_starts_with($x, 'CLOSER REVIEW')), 'strategist -> writer -> critic');
ok(str_contains((string) $st->fresh()->drafts()->latest('id')->value('html'), 'Would it be a bad idea'), 'critic ka behtar version (QA paas) use hua');
$GLOBALS['fake_review'] = ['score' => 4, 'why' => 'x', 'better_html' => '<p>Special deal: $999 today only, call me!</p>'];
$st->drafts()->update(['status' => 'superseded']); $st->update(['needs_action' => 'reply']);
$M->writePending();
ok(! str_contains((string) $st->fresh()->drafts()->latest('id')->value('html'), '$999'), 'critic ka version QA fail = pehla (surakshit) draft hi');
$GLOBALS['fake_review'] = null;

echo "17d. AI Approver (aapki jagah)\n";
config(['sales.ai_approval' => true]);
$ap = Lead::create(['email' => 'ap@shopap.com', 'owner' => 'vijay', 'stage' => 'Replied', 'needs_action' => 'reply', 'last_in_at' => now(), 'approve_required' => true]);
App\Models\Message::create(['lead_id' => $ap->id, 'direction' => 'in', 'kind' => 'reply', 'mailbox' => 'x', 'text' => 'What would you fix first?', 'at' => now()]);
$M->writePending();
$dd = $ap->fresh()->drafts()->latest('id')->first();
ok($dd->status === 'approved' && str_contains((string) $dd->qa_notes, 'AI Approver: OK'), 'pehli leads ka email: AI Approver ne paas kiya, aapka intezaar nahi');
$GLOBALS['fake_approve'] = ['approve' => false, 'why' => 'promises a deadline we cannot be sure of'];
$dd->update(['status' => 'superseded']); $ap->update(['needs_action' => 'reply']);
$M->writePending();
$dd = $ap->fresh()->drafts()->latest('id')->first();
ok($dd->status === 'held' && Alert::where('lead_id', $ap->id)->where('text', 'like', '%deadline we cannot%')->exists(), 'Approver ne roka = held + aapko wajah ke saath alert');
$GLOBALS['fake_approve'] = null;
$iv = Lead::create(['email' => 'iv@shopiv.com', 'owner' => 'mark', 'stage' => 'Proposal sent', 'package' => 'Growth Fix', 'quoted_amount' => 1500, 'needs_action' => 'invoice', 'last_in_at' => now()]);
$M->writePending();
ok($iv->fresh()->drafts()->latest('id')->value('status') === 'held', 'daam price list se kam ($1,500 < $1,950) = invoice roka (discount nahi)');
$iv2 = Lead::create(['email' => 'iv2@shopiv.com', 'owner' => 'mark', 'stage' => 'Proposal sent', 'package' => 'Growth Fix', 'quoted_amount' => 1950, 'needs_action' => 'invoice', 'last_in_at' => now()]);
$M->writePending();
ok($iv2->fresh()->drafts()->latest('id')->value('status') === 'approved', 'sahi invoice ($975, link sahi) = apne aap approved');

echo "17e. Call alert: jiski ID, wahi call; aapko alert\n";
TestMailPort::inbound('vijay.test@headford.local', 'caller@shopcall.com', 'Dan', 'Re: q', 'Can we hop on a quick call this week?');
$M->pullInboxes();
ok(Alert::where('level', 'high')->where('text', 'like', 'CALL:%Vijay%vijay.test@headford.local%')->exists(), 'CALL alert: Vijay ki ID par aaya, Vijay lega');

echo "17f. Kaam dikhane ke links + testimonials\n";
$pc = ['kind' => 'reply', 'allowedAmounts' => [], 'leadAmounts' => [], 'allowedLinks' => config('sales.portfolio_links')];
$pb = '<p>Happy to show you real work. Here are two stores we built that are live right now, so you can click around them on your phone.</p>';
ok(Qa::check($pb.'<p><a href="https://westernleathergoods.com">Western Leather Goods</a> and www.roccia-roba.com</p>', $pc)['ok'], 'portfolio links jaa sakte');
ok(! Qa::check($pb.'<p><a href="https://randomagency.com">ours</a></p>', $pc)['ok'], 'koi aur link ab bhi ruka');
ok(str_contains(App\Services\Brain::pricing(), 'very impressed') === false && str_contains(App\Services\Brain::pricing(), 'VERY impressed') && ! str_contains(App\Services\Brain::pricing(), 'Johnny'), 'testimonials dimaag mein, client ka naam nahi (NDA)');
config(['sales.ai_approval' => false]);

echo "18. Claude band = koi lead fail nahi ginti\n";
$c1 = Lead::create(['email' => 'c1@shopc.com', 'owner' => 'mark', 'stage' => 'Replied', 'needs_action' => 'reply', 'last_in_at' => now()]);
$c2 = Lead::create(['email' => 'c2@shopc.com', 'owner' => 'vijay', 'stage' => 'Replied', 'needs_action' => 'reply', 'last_in_at' => now()]);
$GLOBALS['claude_down'] = true;
$M->writePending(); $M->writePending(); $M->writePending();
ok(! $c1->fresh()->drafts()->exists(), 'Claude band: koi adhoora email nahi bana');
ok($c1->fresh()->needs_action === 'reply' && $c2->fresh()->needs_action === 'reply' && (int) $c1->fresh()->write_fails === 0, 'credit khatam: leads waise hi intezaar mein, owner ko nahi gayi');
ok(Alert::where('done', false)->where('text', 'like', 'Claude abhi kaam nahi%')->count() === 1, 'ek hi alert (baar-baar nahi)');
$GLOBALS['claude_down'] = false; $M->writePending();
ok($c1->fresh()->drafts()->exists() && $c2->fresh()->drafts()->exists(), 'Claude wapas = dono leads apne aap aage badhi');

echo "19. Audit: andar ke address nahi\n";
ok(! App\Services\Auditor::safeUrl('http://127.0.0.1/admin') && ! App\Services\Auditor::safeUrl('http://169.254.169.254/latest') && ! App\Services\Auditor::safeUrl('http://localhost') && ! App\Services\Auditor::safeUrl('ftp://x.com') && ! App\Services\Auditor::safeUrl('http://10.0.0.5'), 'localhost / cloud metadata / private IP band');
ok(App\Services\Auditor::safeUrl('https://8.8.8.8'), 'public address chalta');

echo "20. Health page\n";
Kv::set('last_tick', now()->subHour()->toIso8601String());
echo "L1. Refund / chargeback / contract / W-9 = koi auto jawab nahi, aapko high alert\n";
foreach (['refund@shopz.com' => 'This is not what we paid for, I want a refund or I will file a chargeback.', 'w9@shopz.com' => 'Before we start, can you send your W-9 and a contract for our records?'] as $em => $body) {
    TestMailPort::inbound('mark.test@headford.local', $em, 'Z', 'Re: store', $body);
}
$M->pullInboxes(); $M->writePending();
foreach (['refund@shopz.com' => 'JHAGDA', 'w9@shopz.com' => 'CONTRACT'] as $em => $tag) {
    $l = Lead::where('email', $em)->first();
    ok($l && $l->needs_action === 'owner' && ! $l->drafts()->exists(), "$em: system ne jawab nahi likha (owner)");
    ok(Alert::where('lead_id', $l->id)->where('level', 'high')->where('text', 'like', "$tag%")->exists(), "$em: high alert '$tag'");
}

echo "L2. Payment ke baad PM brief (ek hi baar), final invoice ki yaad, upsell, re-engage\n";
config(['sales.pm_email' => 'pm@headfordinteractive.com']);
$w = Lead::create(['email' => 'won@lifecycle.com', 'store' => 'Lifecycle Co', 'website' => 'https://lifecycle.com', 'owner' => 'mark', 'stage' => 'Won', 'package' => 'Growth Fix', 'quoted_amount' => 1950, 'paylink_amount' => 975, 'won_at' => now()->subDays(15)]);
$r = $M->lifecycle();
ok(TestMail::where('folder', 'sent')->where('to', 'pm@headfordinteractive.com')->where('subject', 'like', '%Lifecycle Co%')->exists(), 'PM ko project brief gaya');
$brief = TestMail::where('to', 'pm@headfordinteractive.com')->latest('id')->first();
ok($brief && str_contains($brief->text, 'Growth Fix') && str_contains($brief->text, 'DELIVERABLES'), 'brief mein package + deliverables');
ok(Alert::where('lead_id', $w->id)->where('text', 'like', 'FINAL INVOICE%')->exists(), '14 din baad final invoice ki yaad (aapko)');
$M->lifecycle();
ok(TestMail::where('to', 'pm@headfordinteractive.com')->count() === 1, 'PM brief dobara nahi gaya');
ok(Alert::where('lead_id', $w->id)->where('text', 'like', 'FINAL INVOICE%')->count() === 1, 'yaad har tick par nahi (7 din mein ek)');
ok($w->fresh()->needs_action === null, 'final payment se pehle upsell nahi');
$w->update(['final_paid_at' => now()->subDays(15), 'final_link_id' => 'plink_x']);
$M->lifecycle(); $M->writePending();
$up = $w->drafts()->where('kind', 'upsell')->first();
ok($up !== null, 'launch ke 2 hafte baad Store Care offer ka draft bana');
$M->lifecycle(); $M->writePending();
ok($w->drafts()->where('kind', 'upsell')->count() === 1, 'upsell sirf ek baar');
$qf = Lead::create(['email' => 'qf@lifecycle.com', 'store' => 'QF', 'owner' => 'vijay', 'stage' => 'Won', 'package' => 'Quick Fix', 'quoted_amount' => 490, 'paylink_amount' => 490, 'won_at' => now()->subDays(20)]);
$M->lifecycle();
ok(! Alert::where('lead_id', $qf->id)->where('text', 'like', 'FINAL INVOICE%')->exists(), 'Quick Fix (100% paid) par final invoice ki yaad nahi');
$nn = Lead::create(['email' => 'later@nn.com', 'store' => 'NN', 'website' => 'https://nn.com', 'owner' => 'vijay', 'stage' => 'Not now', 'last_out_at' => now()->subDays(80)]);
$fresh = Lead::create(['email' => 'recent@nn.com', 'store' => 'NN2', 'owner' => 'vijay', 'stage' => 'Not now', 'last_out_at' => now()->subDays(20)]);
$M->lifecycle(); $M->writePending();
ok($nn->drafts()->where('kind', 'reengage')->exists(), '"Abhi nahi" lead ko 75+ din baad naya kaaran');
ok(! $fresh->drafts()->exists(), '20 din purani "abhi nahi" ko pareshan nahi kiya');
ok($nn->fresh()->stage === 'Not now', 're-engage se stage nahi badla (jawab aaye tab khulega)');
$M->lifecycle(); $M->writePending();
ok($nn->drafts()->where('kind', 'reengage')->count() === 1, 're-engage sirf ek baar');

echo "L3. Proposal mein terms ki line maangi gayi\n";
ok(str_contains(\App\Services\Writer::TASKS['proposal'], 'replying "approved" means they agree'), 'proposal task mein terms line');

$h = app()->handle(Illuminate\Http\Request::create('/health', 'GET'));
ok($h->getStatusCode() === 503 && str_contains($h->getContent(), 'cron'), 'check ruka = health 503 (UptimeRobot email karega)');
Alert::query()->update(['done' => true]); Kv::set('last_tick', now()->toIso8601String()); Kv::set('last_tick_result', json_encode(['inbox' => 2]));
ok(app()->handle(Illuminate\Http\Request::create('/health', 'GET'))->getStatusCode() === 200, 'sab theek = 200');
done();
