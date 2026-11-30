<?php
require __DIR__.'/boot.php';
use App\Models\{Lead, Draft, TestMail, Alert, Message};
use App\Services\{Manager, TestMailPort, Kv};
fakeWorld();
config(['sales.ai_approval' => false]); // yeh file manual-approval raasta jaanchti hai; AI approver loophole_test mein
$M = app(Manager::class);
$past = fn () => Draft::where('status', 'approved')->update(['send_after' => now()->subMinute()]);

echo "1. Sender positive lead -> sahi consultant -> handoff draft\n";
$GLOBALS['sender_events'] = [
    ['id' => 11, 'type' => 'positive', 'domain' => 'buffalojackson.com', 'created_at' => now()->toIso8601String(), 'detail' => ['lead_no' => 7, 'from' => 'Chris@BuffaloJackson.com', 'first_name' => 'Chris', 'class' => 'INTERESTED', 'summary' => 'wants audit', 'reply' => 'Sure, send me what you found.', 'subject' => 'quick question about Buffalo Jackson', 'cold_email' => 'Hi Chris, noticed something on your cart page...', 'account' => 'sam@headfordcommerce.com']],
    ['id' => 12, 'type' => 'positive', 'domain' => 'acme.com', 'detail' => ['lead_no' => 8, 'from' => 'jo@acme.com', 'class' => 'INTERESTED', 'reply' => 'How much?']],
];
$r = $M->tick('test');
$a = Lead::where('email', 'chris@buffalojackson.com')->first(); $b = Lead::where('email', 'jo@acme.com')->first();
ok($a && $a->owner === 'vijay', 'lead #7 (odd) Vijay ko');
ok($b && $b->owner === 'mark', 'lead #8 (even) Mark ko');
ok($a->messages()->where('kind', 'cold')->exists(), 'cold email baatcheet mein juda');
ok($a->drafts()->where('kind', 'handoff')->where('status', 'pending')->exists(), 'pehli 5 leads: handoff draft approval ka intezaar');
ok(TestMail::where('folder', 'sent')->where('to', '!=', 'jiten.headford@gmail.com')->count() === 0, 'approval se pehle lead ko kuch nahi gaya');
$M->tick('again');
ok(Lead::count() === 2, 'same events dobara: duplicate lead nahi');

echo "2. Approve -> Vijay ke mailbox se jata hai, owner BCC\n";
$d = $a->drafts()->where('kind', 'handoff')->first(); $d->update(['status' => 'approved', 'send_after' => now()->subMinute()]);
$M->sendApproved();
$s = TestMail::where('folder', 'sent')->where('to', 'chris@buffalojackson.com')->first();
ok($s && $s->mailbox === 'vijay.test@headford.local', 'Vijay ke mailbox se gaya');
ok($s && str_contains((string) $s->bcc, 'jiten.headford@gmail.com'), 'owner ko BCC copy');
ok($a->fresh()->next_followup_at !== null, 'follow-up set hua');

echo "3. Lead ka jawab (price) -> proposal; QA chalta hai\n";
TestMailPort::inbound('vijay.test@headford.local', 'chris@buffalojackson.com', 'Chris', 'Re: quick question about Buffalo Jackson', 'Thanks. What would it cost to fix all of this?', [], $s->thread_id);
$M->tick('reply');
$p = $a->fresh()->drafts()->latest('id')->first();
ok($p && $p->kind === 'proposal', 'price sawaal -> proposal draft');
ok($a->fresh()->next_followup_at === null, 'jawab aaya to follow-up ruka');
$p->update(['status' => 'approved', 'send_after' => now()->subMinute()]); $M->sendApproved();
ok($a->fresh()->stage === 'Proposal sent' && $a->fresh()->quoted_amount > 0, 'stage Proposal sent + daam record');

echo "4. Haath se jawab (Sent folder) -> system ka draft hata\n";
TestMailPort::inbound('mark.test@headford.local', 'jo@acme.com', 'Jo', 'Re: hello', 'And can you also check our checkout?');
$M->pullInboxes(); $M->writePending();
ok($b->fresh()->drafts()->whereIn('status', ['pending', 'approved', 'held'])->exists(), 'Jo ke liye draft bana');
app(\App\Services\MailPort::class)->send('mark.test@headford.local', ['fromName' => 'Mark Woods', 'to' => 'jo@acme.com', 'subject' => 'Re: hello', 'text' => 'Will do, checking now.', 'html' => '', 'messageId' => '<manual-1@x>']);
$M->pullSent();
ok(! $b->fresh()->drafts()->whereIn('status', ['pending', 'approved', 'held'])->exists(), 'Mark ne khud jawab diya -> draft superseded');
ok($b->fresh()->messages()->where('kind', 'manual')->exists(), 'haath wala jawab record hua');

echo "5. Approve -> invoice -> Razorpay webhook -> Won -> welcome\n";
TestMailPort::inbound('vijay.test@headford.local', 'chris@buffalojackson.com', 'Chris', 'Re: quick question about Buffalo Jackson', 'Looks good. Approved, send the invoice.', [], $s->thread_id);
$M->pullInboxes(); $M->writePending();
$a = $a->fresh(); $inv = $a->drafts()->where('kind', 'invoice')->latest('id')->first();
ok($a->paylink_id && $a->paylink_amount == round($a->quoted_amount / 2), '50% deposit ka link bana');
ok($inv && $inv->status === 'pending' && str_contains($inv->html, $a->paylink_url), 'invoice email hamesha approval par, sahi link ke saath');
$raw = json_encode(['event' => 'payment_link.paid', 'payload' => ['payment_link' => ['entity' => ['id' => $a->paylink_id]]]]);
$bad = app()->handle(Illuminate\Http\Request::create('/webhooks/razorpay', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => 'nakli'], $raw));
ok($bad->getStatusCode() >= 400 && $a->fresh()->stage !== 'Won', 'nakli signature wala webhook thukraya');
$good = app()->handle(Illuminate\Http\Request::create('/webhooks/razorpay', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $raw, 'whsec')], $raw));
ok($good->getStatusCode() === 200 && $a->fresh()->stage === 'Won', 'sahi webhook -> Won');
$M->writePending();
$w = $a->fresh()->drafts()->where('kind', 'welcome')->first();
ok($w !== null, 'welcome draft bana');
ok(! str_contains(implode(' ', $GLOBALS['claude_prompts']), 'every Friday') || str_contains(end($GLOBALS['claude_prompts']), 'project manager'), 'welcome: Friday update project manager se');

echo "6. Unsubscribe / existing client / auto-reply\n";
TestMailPort::inbound('mark.test@headford.local', 'x@other.com', 'X', 'Re: hi', 'Please remove me from your list.');
TestMailPort::inbound('mark.test@headford.local', 'ceo@octavehigher.com', 'O', 'Re: hi', 'Hey, quick question on our store.');
TestMailPort::inbound('mark.test@headford.local', 'noreply@shopify.com', 'Shopify', 'Your bill', 'Invoice attached');
$M->pullInboxes(); $M->writePending();
ok(Lead::where('email', 'x@other.com')->value('stage') === 'Unsubscribed', 'unsubscribe -> band');
$o = Lead::where('email', 'ceo@octavehigher.com')->first();
ok($o && $o->needs_action === 'owner' && ! $o->drafts()->exists(), 'existing client: kuch nahi likha, owner alert');
ok(! Lead::where('email', 'noreply@shopify.com')->exists(), 'system email lead nahi bana');

echo "7. Claude daily limit\n";
config(['sales.claude_max_calls_per_day' => 0]);
TestMailPort::inbound('mark.test@headford.local', 'new@shop.com', 'N', 'Re: hi', 'Tell me more about the audit.');
$M->pullInboxes(); $M->writePending();
ok(Alert::where('text', 'like', 'Claude abhi kaam nahi%')->where('text', 'like', '%limit%')->exists() && Lead::where('email', 'new@shop.com')->value('needs_action') !== 'owner', 'limit par alert, crash nahi, lead owner ko nahi gayi');
config(['sales.claude_max_calls_per_day' => 150]);

echo "8. Test -> live: rehearsal leads archive\n";
config(['sales.mode' => 'live', 'sales.sender_token' => null]);
app()->forgetInstance(\App\Services\MailPort::class);
$M->switchModeIfNeeded();
ok(Lead::where('email', 'chris@buffalojackson.com')->doesntExist(), 'test lead ka email badla (kabhi asli email nahi jayega)');
ok(Lead::where('stage', '!=', 'Archived (test)')->count() === 0, 'saari test leads Archived (test)');
ok(Draft::whereIn('status', ['pending', 'approved', 'held'])->count() === 0, 'koi test draft bhejne layak nahi bacha');
done();
