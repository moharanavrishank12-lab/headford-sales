<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Draft;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SALES MANAGER: har 5 minute niyam wala kaam (bina token). Claude sirf tab jab email/audit likhna ho.
 */
class Manager
{
    const RX = [
        'unsub' => '/\b(unsubscribe|remove me|stop (emailing|contacting)|take me off|do not (email|contact))\b/i',
        'notInterested' => "/\b(not interested|no thanks|no thank you|we('| a)re (all )?set|not a fit|pass on this)\b/i",
        'auto' => '/\b(out of (the )?office|automatic reply|auto-?reply|on vacation|away from (my )?(desk|email)|delivery status notification|undeliverable)\b/i',
        'approve' => "/\b(approved|send (me |us )?(the |an )?invoice|ready to (start|pay|go)|let'?s (do it|start|go ahead|proceed)|go ahead|where do i pay|how do i pay)\b/i",
        'notYet' => "/\b(not|n't|no|never|hold off|wait|later|maybe|unless|until|before we|if we)\b[^.?!\n]{0,40}\b(approved|invoice|ready|go ahead|start|pay|proceed|do it)\b|\b(approved|go ahead)\b[^.?!\n]{0,20}\b(yet|later)\b/i",
        'call' => "/\b(call|phone|zoom|google meet|meet|talk|speak)\b.*\?|\b(can we|let'?s|could we) (talk|speak|hop on|jump on|have a call|meet)\b/i",
        'price' => '/\b(price|pricing|cost|quote|proposal|package|deliverables?|how much|budget|estimate)\b/i',
        'audit' => "/\b(audit|what('| i)s wrong|what issues|which errors|what errors|show me|send (it|the report|the audit))\b/i",
        // Kanooni / paise ke jhagde: system jawab nahi deta, aapko turant
        'dispute' => '/\b(refund|charge ?back|dispute|lawyer|attorney|legal action|scam|fraud|small claims|bbb complaint|report you)\b/i',
        'legal' => '/\b(contract|agreement|w-?9|w-?8|nda|non-disclosure|terms (and|&) conditions|tax id|ein|certificate of insurance|vendor form|purchase order)\b/i',
    ];
    const SYSTEM_SENDER = '/^(no-?reply|do-?not-?reply|mailer-daemon|postmaster|bounces?|notifications?|notify|newsletters?)[@+.-]/i';
    // In naamon se insaan bhi likh sakta hai (support@theirstore.com): tabhi chhodo jab mail bulk/automatic ho
    const SOFT_SENDER = '/^(news|alerts?|updates?|marketing|billing|invoices?|receipts?|support|hello|team)[@+.-]/i';
    const SYSTEM_DOMAIN = '/@(.*\.)?(shopify\.com|google\.com|facebookmail\.com|instantly\.ai|stripe\.com|razorpay\.com|paypal\.com|linkedin\.com|mailchimp\.com|klaviyo\.com|amazonses\.com)$/i';
    const STAGE_AFTER = ['upsell' => null, 'reengage' => null, 'handoff' => null, 'audit' => 'Audit sent', 'reply' => null, 'meet' => null, 'proposal' => 'Proposal sent', 'invoice' => 'Invoice sent', 'close' => 'Lost', 'welcome' => 'Won', 'weekly' => 'Won', 'followup' => null];

    public function __construct(private MailPort $mail, private Writer $writer, private Auditor $auditor, private Razorpay $rzp, private SenderBridge $bridge) {}

    public static function mailboxOf(string $owner): string
    {
        $c = config("sales.consultants.$owner");
        return strtolower(config('sales.mode') === 'live' ? $c['email'] : $c['test_email']);
    }

    /** Live leads (test rehearsal wali archived leads nahi gini jaati) - "pehli 5 leads approval" isi se */
    public static function liveLeadCount(): int
    {
        return Lead::where('stage', '!=', 'Archived (test)')->count();
    }

    /** Auto-Submitted header: "no" (ya khaali) = insaan ne likha; baaki = machine */
    public static function isAuto(array $m): bool
    {
        $v = strtolower(trim((string) ($m['autoSubmitted'] ?? '')));
        return $v !== '' && $v !== 'no';
    }

    /** Hamara apna aadmi / domain (colleague, owner, project manager) - kabhi lead nahi */
    public static function isInternal(string $email): bool
    {
        $email = strtolower($email);
        if ($email === strtolower((string) config('sales.owner_email'))) return true;
        $d = Text::domainOf($email);
        foreach (config('sales.internal_domains', []) as $x) if ($d === $x || str_ends_with($d, ".$x")) return true;
        return false;
    }

    public static function isExistingClient(string $email, ?string $website): bool
    {
        $e = strtolower($email); $d = Text::domainOf($e);
        foreach (config('sales.past_clients_block', []) as $x) {
            $x = strtolower(trim($x));
            if ($x !== '' && ($x[0] === '@' ? $d === substr($x, 1) || str_ends_with($d, '.'.substr($x, 1)) : $e === $x)) return true;
        }
        $d = Text::domainOf($email); $w = strtolower(preg_replace('/^www\./', '', (string) $website));
        foreach (config('sales.existing_clients') as $x) {
            $x = strtolower($x);
            if (str_contains($x, '@') ? strtolower($email) === $x : (str_contains($x, '.') ? ($d === $x || str_ends_with($d, ".$x") || $w === $x) : (str_contains(preg_replace('/[^a-z0-9]/', '', $d), $x) || str_contains(preg_replace('/[^a-z0-9]/', '', $w), $x)))) {
                return true;
            }
        }
        return false;
    }

    // ---------------- 1. Inbox padhna ----------------
    public function pullInboxes(): int
    {
        $ours = array_map(fn ($o) => self::mailboxOf($o), array_keys(config('sales.consultants')));
        $ours[] = strtolower(config('sales.alerts_mailbox'));
        $since = Kv::get('mode_started_at') ? \Carbon\Carbon::parse(Kv::get('mode_started_at')) : null;
        $n = 0;
        foreach (array_keys(config('sales.consultants')) as $owner) {
            $box = self::mailboxOf($owner);
            foreach (array_reverse($this->mail->list($box, 'inbox', 7, 300)) as $item) {
                $ext = "$box:{$item['id']}";
                if (Message::where('ext_id', $ext)->exists() || Kv::get("seen:$ext")) continue;
                $m = $this->mail->get($box, $item['id']);
                $known = Lead::where('email', $m['from'])->exists();
                $bulk = $m['listUnsubscribe'] || preg_match('/bulk|list|junk/i', (string) $m['precedence']);
                $skip = in_array($m['from'], $ours, true) || self::isInternal($m['from'])
                    || ($since && $m['date'] && $m['date']->lt($since))
                    || collect(config('sales.cold_domains'))->contains(fn ($cd) => str_ends_with($m['from'], "@$cd") || str_ends_with($m['from'], ".$cd"))
                    || ! filter_var($m['from'], FILTER_VALIDATE_EMAIL)
                    || (! $known && (preg_match(self::SYSTEM_SENDER, $m['from']) || preg_match(self::SYSTEM_DOMAIN, $m['from']) || $bulk
                        || (preg_match(self::SOFT_SENDER, $m['from']) && ($bulk || self::isAuto($m)))));
                // Ek hi email Mark aur Vijay dono ko (CC) aaya: ek hi baar
                if (! $skip && $m['messageId'] && Message::where('message_id', $m['messageId'])->where('direction', 'in')->exists()) $skip = true;
                if ($skip) { Kv::set("seen:$ext", 1); continue; }
                $this->ingest($owner, $box, $ext, $m);
                $n++;
            }
        }
        // Spam mein kisi hamari lead ka jawab? - aapko turant batao (system spam se jawab nahi deta)
        foreach (array_keys(config('sales.consultants')) as $owner) {
            $box = self::mailboxOf($owner);
            try {
                foreach ($this->mail->list($box, 'spam', 7, 50) as $item) {
                    if (Kv::get("spam:$box:{$item['id']}")) continue;
                    Kv::set("spam:$box:{$item['id']}", 1);
                    $m = $this->mail->get($box, $item['id']);
                    if ($l = Lead::where('email', $m['from'])->where('stage', '!=', 'Archived (test)')->first()) {
                        Note::alert('high', "{$l->label()} ka email $box ke SPAM mein gaya. Gmail mein \"Not spam\" dabao - phir system jawab dega.", $l->id);
                    }
                }
            } catch (Throwable $e) { /* spam check zaroori nahi */ }
        }
        return $n;
    }

    public function ingest(string $owner, string $box, string $ext, array $m): Lead
    {
        $email = $m['from']; $body = $m['text'] ?: Text::htmlToText($m['html']); $fresh = Text::newest($body);
        $lead = Lead::where('email', $email)->first();
        if (! $lead) {
            $dom = Text::domainOf($email);
            $same = $dom && ! in_array($dom, Text::FREE_MAIL, true) ? Lead::where('email', 'like', "%@$dom")->orderBy('id')->first() : null;
            $site = Text::guessWebsite($email, $body);
            $approve = self::liveLeadCount() < config('sales.approve_first_n_leads');
            $lead = Lead::create(['email' => $email, 'name' => $m['fromName'] ?: null, 'website' => $site, 'store' => $site ? explode('.', $site)[0] : null,
                'owner' => $same?->owner ?? $owner, 'stage' => 'New', 'approve_required' => $same ? true : $approve,
                'thread_subject' => preg_replace('/^(re|fwd?):\s*/i', '', $m['subject']), 'thread_id' => $m['threadId']]);
            if ($same) Note::alert('normal', "$email usi company se hai jisse {$same->email}; ".config("sales.consultants.{$same->owner}.name").' ke paas rakha. Jawab se pehle dekh lo.', $same->id);
            Note::lead($lead->id, 'Naya lead '.config("sales.consultants.$owner.name").' ke inbox se ('.($site ?: 'website nahi').')'.($lead->approve_required ? ' - approval required' : ''));
        } elseif ($lead->owner !== $owner) {
            Note::alert('normal', "$email ne ".config("sales.consultants.$owner.name").' ko likha, lekin lead '.config("sales.consultants.{$lead->owner}.name").' ki hai. Wahin rakha.', $lead->id);
        }
        if (! $lead->website && ($w = Text::guessWebsite($email, $body))) $lead->update(['website' => $w, 'store' => $lead->store ?: explode('.', $w)[0]]);
        if ($lead->wasRecentlyCreated && $m['threadId']) $this->importThread($lead, $box, $m['threadId'], $m['id']);
        // Wahi jawab cold inbox (sender) se pehle hi aa chuka? (reply-all) - record karo, dobara kaam nahi
        $dupOfCold = $lead->messages()->where('direction', 'in')->where('mailbox', '!=', $box)->where('at', '>=', now()->subDays(3))->get()
            ->contains(fn ($x) => self::sameText($x->text, $body));
        Message::create(['lead_id' => $lead->id, 'direction' => 'in', 'mailbox' => $box, 'ext_id' => $ext, 'message_id' => $m['messageId'], 'subject' => $m['subject'], 'text' => $body, 'html' => $m['html'], 'at' => now()]);
        if ($dupOfCold) {
            $lead->update(['last_message_id' => $m['messageId'] ?: $lead->last_message_id, 'thread_id' => $m['threadId'] ?: $lead->thread_id]);
            Note::lead($lead->id, 'Yahi jawab cold inbox se bhi aaya tha - dobara kaam nahi');
            return $lead->fresh();
        }

        $action = 'reply';
        if (preg_match(self::RX['auto'], $fresh) || self::isAuto($m)) $action = 'ignore_auto';
        elseif (preg_match(self::RX['unsub'], $fresh)) $action = 'unsub';
        elseif (preg_match(self::RX['dispute'], $fresh)) $action = 'dispute';
        elseif (preg_match(self::RX['legal'], $fresh)) $action = 'legal';
        elseif (preg_match(self::RX['notInterested'], $fresh)) $action = 'close';
        elseif (preg_match(self::RX['approve'], $fresh) && ! preg_match(self::RX['notYet'], $fresh) && in_array($lead->stage, ['Proposal sent', 'Negotiation', 'Invoice sent'], true)) $action = 'invoice';
        elseif (preg_match(self::RX['call'], $fresh)) $action = 'meet';
        elseif (preg_match(self::RX['price'], $fresh)) $action = 'proposal';
        elseif (preg_match(self::RX['audit'], $fresh) || $lead->stage === 'New') $action = 'audit';
        if ($m['attachments']) Note::alert('high', "$email ne file bheji. Mailbox mein kholo; jawab aapki approval ka intezaar karega.", $lead->id);

        $upd = ['last_in_at' => now(), 'last_message_id' => $m['messageId'] ?: $lead->last_message_id, 'thread_id' => $m['threadId'] ?: $lead->thread_id];
        if ($m['attachments']) $upd['review_next'] = true;
        if (self::isExistingClient($email, $lead->website) && $lead->stage !== 'Won') {
            $upd += ['needs_action' => 'owner', 'next_followup_at' => null];
            Note::alert('high', "Existing client {$lead->label()} ne likha: \"".mb_substr($fresh, 0, 160).'". Kuch nahi bheja - khud jawab do.', $lead->id);
        } elseif ($action === 'ignore_auto') {
            if ($lead->next_followup_at) $upd['next_followup_at'] = $lead->next_followup_at->addDays(3);
            Note::lead($lead->id, 'Auto-reply aaya; follow-up 3 din aage');
        } elseif ($action === 'unsub') {
            $upd += ['stage' => 'Unsubscribed', 'needs_action' => null, 'next_followup_at' => null];
            Note::lead($lead->id, 'Band karne ko kaha. Ab koi email nahi.');
        } elseif ($action === 'dispute' || $action === 'legal') {
            $upd += ['needs_action' => 'owner', 'next_followup_at' => null];
            Note::alert('high', ($action === 'dispute' ? 'JHAGDA / REFUND: ' : 'CONTRACT / KAGAZ: ')."{$lead->label()} ne likha: \"".mb_substr($fresh, 0, 220).'". System ne jawab NAHI diya - yeh aapka faisla hai.', $lead->id);
        } elseif ($lead->stage === 'Won') {
            $upd['needs_action'] = 'owner';
            Note::alert('high', "Client {$lead->label()} ne likha: \"".mb_substr($fresh, 0, 160).'" - khud jawab do ya system ko batao kya likhna hai.', $lead->id);
        } else {
            $upd += ['needs_action' => $action, 'next_followup_at' => null, 'followups_sent' => 0];
            if ($action === 'close') $upd['stage'] = 'Lost';
            elseif (in_array($lead->stage, ['Proposal sent', 'Invoice sent'], true)) $upd['stage'] = 'Negotiation';
            elseif (in_array($lead->stage, ['Not now', 'Lost', 'Unsubscribed', 'On hold'], true)) { $upd['stage'] = 'Replied'; Note::lead($lead->id, "Lead ne dobara likha; \"{$lead->stage}\" se wapas khula"); }
            if ($action === 'meet') {
                $who = config("sales.consultants.{$lead->owner}.name"); $box = self::mailboxOf($lead->owner);
                $upd['meet_requested'] = true;
                Note::alert('high', "CALL: {$lead->label()} ($lead->email) $who se baat karna chahte hain ($box par). Unke shabd: \"".mb_substr($fresh, 0, 200)."\". Call $who lega - Google Meet ke 2 time (8:30 AM-2:30 PM New York = 7 PM-1 AM IST) $box se bhejo. System ne email se jawab de diya hai.", $lead->id);
            }
        }
        if ($action !== 'ignore_auto') $lead->drafts()->whereIn('status', ['pending', 'approved', 'held'])->update(['status' => 'superseded']);
        $lead->update($upd);
        return $lead->fresh();
    }

    /**
     * Deal ke baad ka safar (koi deal / paisa / client haath se na jaaye):
     * 1. Payment aate hi project manager ko poora brief  2. Final 50% invoice ki yaad (aapko)
     * 3. Launch ke 2 hafte baad Store Care offer (+ referral)  4. "Abhi nahi" leads ko 75 din baad naya kaaran
     */
    public function lifecycle(): array
    {
        $out = ['pm' => 0, 'final' => 0, 'upsell' => 0, 'reengage' => 0];
        foreach (Lead::where('stage', 'Won')->get() as $l) {
            $n = $l->notes ?: [];
            if (empty($n['pm_brief_at'])) { $this->sendPmBrief($l); $n['pm_brief_at'] = now()->toIso8601String(); $l->update(['notes' => $n]); $out['pm']++; }
            // Final invoice ki yaad: 14 din baad, phir har 7 din (Quick Fix poora paid hota hai)
            if ($l->package !== 'Quick Fix' && ! $l->final_link_id && $l->won_at && $l->won_at->lt(now()->subDays(14))
                && (empty($n['final_reminded_at']) || \Carbon\Carbon::parse($n['final_reminded_at'])->lt(now()->subDays(7)))) {
                Note::alert('high', "FINAL INVOICE: {$l->label()} ka project ".$l->won_at->diffInDays(now())." din se chal raha hai. Store ready ho to Dashboard > lead > \"Store ready: final 50% invoice\" dabao.", $l->id);
                $n['final_reminded_at'] = now()->toIso8601String(); $l->update(['notes' => $n]); $out['final']++;
            }
            // Launch ke 14 din baad: Store Care offer (ek baar)
            $launched = $l->final_paid_at ?: ($l->package === 'Quick Fix' ? $l->won_at : null);
            if ($launched && $launched->lt(now()->subDays(14)) && empty($n['upsell_at']) && ! $l->needs_action && ! $l->drafts()->whereIn('status', ['pending', 'approved', 'held'])->exists()) {
                $n['upsell_at'] = now()->toIso8601String(); $l->update(['notes' => $n, 'needs_action' => 'upsell']); $out['upsell']++;
            }
        }
        // "Abhi nahi" leads: 75 din baad ek naya, kaam ka kaaran (ek baar)
        foreach (Lead::where('stage', 'Not now')->whereNotNull('last_out_at')->where('last_out_at', '<', now()->subDays(75))->whereNull('needs_action')->get() as $l) {
            $n = $l->notes ?: [];
            if (! empty($n['reengage_at']) || self::isExistingClient($l->email, $l->website)) continue;
            $n['reengage_at'] = now()->toIso8601String(); $l->update(['notes' => $n, 'needs_action' => 'reengage']); $out['reengage']++;
        }
        return $out;
    }

    /** Project manager ko brief: kya bika, kya dena hai, store ki kamiyan, lead ki baatein */
    public function sendPmBrief(Lead $l): void
    {
        $to = config('sales.pm_email') ?: config('sales.owner_email');
        $pricing = Brain::pricing();
        $deliv = preg_match('/\*\*'.preg_quote((string) $l->package, '/').' - .*?(?=\n\*\*|\n## |\z)/s', $pricing, $m) ? $m[0] : '(package: '.$l->package.')';
        $audit = $l->latestAudit();
        $find = collect($audit['findings'] ?? [])->take(7)->map(fn ($f) => '- ['.($f['priority'] ?? '').'] '.($f['title'] ?? '').': '.($f['detail'] ?? ''))->implode("\n");
        $said = $l->messages()->where('direction', 'in')->latest('at')->limit(4)->get()->reverse()->map(fn ($x) => '- '.mb_substr(Text::newest((string) $x->text), 0, 300))->implode("\n");
        $consultant = config("sales.consultants.{$l->owner}.name");
        $text = "NAYA PROJECT - payment aa gaya\n\nStore: ".($l->store ?: '-')."\nWebsite: ".($l->website ?: '-')."\nClient email: {$l->email}\nSales: $consultant (".self::mailboxOf($l->owner).")\nPackage: {$l->package} - \${$l->quoted_amount} (paid now: \${$l->paylink_amount})\n\n"
            ."DELIVERABLES (sirf yahi vaada hua hai):\n$deliv\n\nAUDIT MEIN MILI KAMIYAN:\n".($find ?: '(audit nahi)')."\n\nCLIENT NE KYA KAHA (aakhri baatein):\n".($said ?: '-')
            ."\n\nAGLE KADAM: welcome email client ko gaya hai (collaborator access, logo, fonts, colors maange). Friday update aap bhejoge. Store ready hone par Sales dashboard se final 50% invoice.\nDashboard: ".rtrim((string) config('app.url'), '/')."/lead/{$l->id}";
        $this->mail->send(OwnerMail::sender(), ['fromName' => config('sales.alerts_name'), 'to' => $to, 'bcc' => $to === config('sales.owner_email') ? [] : [config('sales.owner_email')],
            'subject' => "Naya project: ".($l->store ?: $l->email)." - {$l->package}", 'text' => $text, 'html' => '<pre style="font-family:Arial,sans-serif;white-space:pre-wrap">'.e($text).'</pre>']);
        Note::lead($l->id, "Project manager ko brief bheja ($to)");
    }

    public static function sameText(?string $a, ?string $b): bool
    {
        $n = fn ($x) => mb_substr(preg_replace('/\s+/', ' ', strtolower(trim(Text::newest((string) $x)))), 0, 300);
        return $n($a) !== '' && $n($a) === $n($b);
    }

    /** Naya lead jiski baatcheet pehle se chal rahi thi (jaise PC system ke time ki): purani thread padh lo taaki jawab sandarbh ke saath ho */
    public function importThread(Lead $lead, string $box, string $threadId, string $skipId): void
    {
        try {
            $n = 0;
            foreach ($this->mail->thread($box, $threadId) as $t) {
                if ($t['id'] === $skipId || $n >= 12) continue;
                if (Message::where('ext_id', "$box:{$t['id']}")->exists()) continue;
                $out = strtolower($t['from']) === strtolower($box);
                Message::create(['lead_id' => $lead->id, 'direction' => $out ? 'out' : 'in', 'kind' => $out ? 'manual' : 'reply', 'mailbox' => $box, 'ext_id' => "$box:{$t['id']}",
                    'message_id' => $t['messageId'], 'subject' => $t['subject'], 'text' => $t['text'], 'html' => $t['html'], 'at' => $t['date'] ?? now()]);
                Kv::set("seen:$box:{$t['id']}", 1);
                $n++;
            }
            if ($n) Note::lead($lead->id, "Purani baatcheet ke $n email thread se jode (sandarbh ke liye)");
        } catch (Throwable $e) {
            Note::lead($lead->id, 'Purani thread nahi padh paya: '.mb_substr($e->getMessage(), 0, 150));
        }
    }

    /** Sent folder: kisi ne mailbox se haath se jawab diya to system dobara nahi bhejega */
    public function pullSent(): int
    {
        $n = 0;
        foreach (array_keys(config('sales.consultants')) as $owner) {
            $box = self::mailboxOf($owner);
            foreach ($this->mail->list($box, 'sent', 3, 200) as $item) {
                $ext = "$box:{$item['id']}";
                if (Message::where('ext_id', $ext)->exists() || Kv::get("seen:$ext")) continue;
                $m = $this->mail->get($box, $item['id']);
                if (Message::where('message_id', $m['messageId'])->where('direction', 'out')->exists()) { Kv::set("seen:$ext", 1); continue; } // system ka apna
                $lead = Lead::whereIn('email', $m['to'])->first();
                if (! $lead) { Kv::set("seen:$ext", 1); continue; }
                Message::create(['lead_id' => $lead->id, 'direction' => 'out', 'kind' => 'manual', 'mailbox' => $box, 'ext_id' => $ext, 'message_id' => $m['messageId'], 'subject' => $m['subject'], 'text' => $m['text'], 'html' => $m['html'], 'at' => now()]);
                $lead->drafts()->whereIn('status', ['pending', 'approved', 'held'])->update(['status' => 'superseded']);
                $lead->update(['needs_action' => null, 'last_out_at' => now(), 'followups_sent' => 0, 'next_followup_at' => now()->addDays(config('sales.followup_days')[0]), 'stage' => $lead->stage === 'New' ? 'Replied' : $lead->stage]);
                Note::lead($lead->id, "Mailbox se haath se jawab gaya ($box) - system ka draft hataya, follow-up phir se gina");
                $n++;
            }
        }
        return $n;
    }

    // ---------------- 2. Likhna ----------------
    public function ensureAudit(Lead $lead): ?array
    {
        if (! $lead->website) return null;
        if ($a = $lead->latestAudit()) return $a;
        try {
            $last = $lead->messages()->where('direction', 'in')->latest('id')->first();
            ['facts' => $facts, 'result' => $res] = $this->auditor->audit($lead->website, $last ? mb_substr(Text::newest($last->text), 0, 600) : '', $lead->notes['pc_audit'] ?? null);
            $aov = ($facts['currency'] ?? '') === 'USD' ? ($facts['aov_estimate'] ?? $res['aov_used'] ?? null) : null;
            $lead->audits()->create(['website' => $facts['base'] ?? $lead->website, 'aov' => $aov, 'facts' => $facts, 'findings' => $res]);
            $lead->update(['aov' => $aov ?? $lead->aov, 'store' => $res['store_name'] ?? $lead->store]);
            Note::lead($lead->id, 'Website audit: '.count($res['findings'] ?? []).' kamiyan, average daam '.($aov ? '$'.round($aov) : 'pata nahi'));
            return $lead->fresh()->latestAudit();
        } catch (ClaudeDown $e) {
            throw $e; // Claude band: bina audit adhoora email mat likho - baad mein poora
        } catch (Throwable $e) {
            Note::alert('normal', "Audit nahi hua ({$lead->website}): {$e->getMessage()}. Bina audit jawab.", $lead->id);
            return null;
        }
    }

    public function makeDraft(Lead $lead, string $kind, array $extra = []): string
    {
        $audit = in_array($kind, ['audit', 'reply', 'proposal', 'followup', 'meet', 'handoff', 'reengage'], true) ? $this->ensureAudit($lead) : null;
        $lead = $lead->fresh();
        $real = $kind === 'audit' && ! $audit ? 'reply' : $kind;
        $w = $this->writer->write($lead, $real, $audit, $extra);
        $review = $w['qa']['review'] ?? [];
        $status = ! $w['qa']['ok'] ? 'held' : (($real === 'invoice' || $lead->review_next || $review || ($lead->approve_required && $real !== 'weekly')) ? 'pending' : 'approved');
        $approverNote = '';
        // Aapke OK ki jagah AI Approver (Sales Director) - paas = turant approved; fail = held + aapko alert
        if ($status === 'pending' && config('sales.ai_approval')) {
            $flags = array_merge($review, $lead->review_next ? ['lead attached a file or wrote something unclear - we cannot see attachments'] : [], $lead->approve_required ? ['one of our first live leads - extra care'] : []);
            $ap = app(Approver::class)->review($lead, $real, $w, $extra, $flags);
            $status = $ap['ok'] ? 'approved' : 'held';
            $approverNote = ($ap['ok'] ? 'AI Approver: OK - ' : 'AI Approver ne roka: ').$ap['why'];
        }
        if ($lead->review_next) $lead->update(['review_next' => false]);
        $lead->drafts()->create(['kind' => $real, 'subject' => $w['subject'], 'html' => $w['html'], 'text' => $w['text'], 'status' => $status,
            'qa_notes' => implode("\n", array_filter(array_merge($w['qa']['problems'], array_map(fn ($x) => "Dekh lo: $x", $review), [$approverNote]))), 'technique' => $w['technique'],
            'meta' => ['pkg' => ['name' => $w['pkg']['name'], 'price' => $w['pkg']['price']], 'payback' => $w['payback']] + ($extra['meta'] ?? []),
            'send_after' => Clock::humanSendTime($real)]);
        Note::lead($lead->id, "Draft $real likha ($status)");
        if ($status === 'held') Note::alert('high', "{$lead->label()} ka email roka gaya: ".($w['qa']['problems'][0] ?? $approverNote).' - dashboard par dekho (Approve / Dobara likho)', $lead->id);
        if ($status === 'pending') Note::alert('normal', "Approval chahiye: {$lead->label()} ($real)", $lead->id);
        return $status;
    }

    public function invoiceFlow(Lead $lead): void
    {
        if (! $lead->quoted_amount) {
            $lead->update(['needs_action' => 'owner']);
            Note::alert('high', "{$lead->label()} ne approve kiya, lekin package ka daam record mein nahi. Lead page par package set karo.", $lead->id);
            return;
        }
        if (! Razorpay::ready()) {
            Note::alert('high', "{$lead->label()} ne \${$lead->quoted_amount} approve kiya. Razorpay keys abhi nahi - invoice ruka hai.", $lead->id);
            return;
        }
        // Quick Fix chhota kaam: poora 100% ek baar mein; baaki packages 50% pehle
        $deposit = $lead->package === 'Quick Fix' ? (float) $lead->quoted_amount : (float) round($lead->quoted_amount / 2);
        if (! $lead->paylink_id) {
            $l = $this->rzp->createLink($deposit, "HeadFord Interactive - {$lead->package} - ".($lead->package === 'Quick Fix' ? 'full payment' : '50% to start'), $lead->id, $lead->name, $lead->email);
            $lead->update(['paylink_id' => $l['id'], 'paylink_url' => $l['short_url'], 'paylink_amount' => $deposit]);
            Note::lead($lead->id, "Razorpay link bana: \$$deposit ({$l['id']})");
        }
        $this->makeDraft($lead->fresh(), 'invoice', ['paylink' => $lead->fresh()->paylink_url, 'amount' => $deposit, 'what' => $lead->package === 'Quick Fix' ? 'full payment for Quick Fix' : "50% deposit for {$lead->package}"]);
    }

    public function writePending(): int
    {
        $n = 0;
        $leads = Lead::whereIn('needs_action', ['reply', 'audit', 'proposal', 'meet', 'close', 'invoice', 'handoff', 'welcome', 'followup', 'upsell', 'reengage'])
            ->whereDoesntHave('drafts', fn ($q) => $q->whereIn('status', ['pending', 'approved', 'held']))->orderBy('last_in_at')->get();
        foreach ($leads as $lead) {
            if ($lead->stage !== 'Won' && self::isExistingClient($lead->email, $lead->website)) {
                $lead->update(['needs_action' => 'owner']);
                Note::alert('high', "{$lead->label()} existing clients ki list mein hai. Kuch nahi bheja - khud sambhalo.", $lead->id);
                continue;
            }
            try {
                $lead->needs_action === 'invoice' ? $this->invoiceFlow($lead) : $this->makeDraft($lead, $lead->needs_action);
                $lead->update(['write_fails' => 0]);
                $n++;
            } catch (ClaudeDown $e) {
                // Lead ki galti nahi: koi lead "fail" nahi gini jaati; Claude theek hote hi sab apne aap aage badhegi
                Note::alert('high', 'Claude abhi kaam nahi kar raha - emails likhna ruka hai (leads surakshit, Claude theek hote hi apne aap chalenge). Wajah: '.mb_substr($e->getMessage(), 0, 160));
                break;
            } catch (Throwable $e) {
                $f = $lead->write_fails + 1;
                $lead->update(['write_fails' => $f >= 2 ? 0 : $f] + ($f >= 2 ? ['needs_action' => 'owner'] : []));
                Note::alert('high', "{$lead->label()} ka email nahi likh paya".($f >= 2 ? ' (do baar - roka, lead page dekho)' : '').": {$e->getMessage()}", $lead->id);
            }
        }
        return $n;
    }

    // ---------------- 3. Bhejna ----------------
    public function sendApproved(): int
    {
        $n = 0;
        foreach (Draft::where('status', 'approved')->with('lead')->orderBy('id')->get() as $d) {
            $lead = $d->lead;
            // Aakhri suraksha: draft approve hone ke baad lead band/unsubscribe/archive ho gayi ya existing client nikli - mat bhejo
            $closed = in_array($lead->stage, ['Unsubscribed', 'Archived (test)'], true) || ($lead->stage === 'Lost' && $d->kind !== 'close')
                || ($lead->stage !== 'Won' && self::isExistingClient($lead->email, $lead->website)) || ! filter_var($lead->email, FILTER_VALIDATE_EMAIL) || self::isInternal($lead->email);
            if ($closed) {
                $d->update(['status' => 'superseded', 'qa_notes' => trim($d->qa_notes."\nNahi bheja: lead {$lead->stage} / existing client / galat email")]);
                Note::lead($lead->id, "Draft {$d->kind} nahi bheja (lead {$lead->stage})");
                continue;
            }
            if ($d->kind === 'followup' && ! Clock::inFollowupHours()) continue;
            if ($d->send_after && $d->send_after->isFuture()) continue;
            $c = config("sales.consultants.{$lead->owner}");
            $box = self::mailboxOf($lead->owner);
            // Har draft ka apna pakka Message-ID: pichli koshish mein Gmail ne bhej diya tha par error aaya, to dobara mat bhejo
            $meta = $d->meta ?: [];
            if (empty($meta['msgid'])) { $meta['msgid'] = Mime::msgId($box); $d->update(['meta' => $meta]); }
            try {
                $already = $d->send_fails > 0 ? $this->mail->findSent($box, $meta['msgid']) : null;
                $r = $already ? $already + ['messageId' => $meta['msgid']] : $this->mail->send($box, ['fromName' => $c['name'], 'to' => $lead->email, 'bcc' => $lead->approve_required ? [config('sales.owner_email')] : [],
                    'subject' => $d->subject, 'text' => $d->text, 'html' => $d->html, 'inReplyTo' => $lead->last_message_id, 'references' => $lead->last_message_id,
                    'threadId' => $lead->thread_id, 'messageId' => $meta['msgid']]);
                if ($already) Note::lead($lead->id, "Pichli baar error aaya tha par email chala gaya tha - dobara nahi bheja");
            } catch (Throwable $e) {
                $f = $d->send_fails + 1; $d->update(['send_fails' => $f]);
                if ($f >= 3) { $d->update(['status' => 'failed', 'qa_notes' => 'Bhejna 3 baar fail: '.$e->getMessage()]); $lead->update(['needs_action' => 'owner']); }
                Note::alert('high', "Email nahi gaya ({$d->kind} -> {$lead->email})".($f >= 3 ? ' 3 baar - roka' : ', phir koshish hogi').": {$e->getMessage()}", $lead->id);
                if (preg_match('/permission|token|Connect|cURL|timed out|Could not resolve/i', $e->getMessage())) break;
                continue;
            }
            $d->update(['status' => 'sent', 'sent_at' => now()]);
            Message::create(['lead_id' => $lead->id, 'direction' => 'out', 'kind' => $d->kind, 'mailbox' => $box, 'ext_id' => "$box:{$r['id']}", 'message_id' => $r['messageId'], 'subject' => $d->subject, 'text' => $d->text, 'html' => $d->html, 'at' => now()]);
            $meta = $d->meta ?: [];
            $upd = ['last_out_at' => now(), 'needs_action' => null, 'thread_id' => $r['threadId'] ?: $lead->thread_id, 'last_message_id' => $r['messageId']];
            $st = ! empty($meta['final']) ? null : (self::STAGE_AFTER[$d->kind] ?? null);
            if ($d->kind === 'close' && $lead->stage === 'Not now') $st = null; // "abhi nahi" wali lead Lost nahi
            if ($st) $upd['stage'] = $st; elseif ($lead->stage === 'New') $upd['stage'] = 'Replied';
            if ($d->kind === 'proposal' && ! empty($meta['pkg'])) { $upd['package'] = $meta['pkg']['name']; $upd['quoted_amount'] = $meta['pkg']['price']; }
            $days = config('sales.followup_days');
            if (in_array($d->kind, ['audit', 'reply', 'proposal', 'invoice', 'handoff'], true) && empty($meta['final']) && $lead->stage !== 'Won') { $upd['followups_sent'] = 0; $upd['next_followup_at'] = now()->addDays($days[0]); }
            if ($d->kind === 'followup') {
                $k = $lead->followups_sent + 1; $upd['followups_sent'] = $k;
                $upd['next_followup_at'] = $k < count($days) ? now()->addDays($days[$k] - $days[$k - 1]) : null;
                if ($k >= count($days)) {
                    if ($lead->stage === 'Invoice sent') Note::alert('high', "{$lead->email} ne 3 reminder ke baad bhi payment nahi kiya. Aapka faisla.", $lead->id);
                    else $upd['stage'] = 'Not now';
                }
            }
            if (in_array($d->kind, ['close', 'welcome', 'weekly', 'meet'], true)) $upd['next_followup_at'] = null;
            $lead->update($upd);
            Note::lead($lead->id, "Bheja: {$d->kind} ({$c['name']})");
            $n++;
        }
        return $n;
    }

    // ---------------- 4. Follow-ups ----------------
    public function followups(): int
    {
        if (! Clock::inFollowupHours()) return 0;
        $n = 0;
        foreach (Lead::whereNotNull('next_followup_at')->where('next_followup_at', '<=', now())->whereNull('needs_action')
            ->whereNotIn('stage', ['Won', 'Lost', 'Unsubscribed', 'Not now', 'On hold', 'Archived (test)'])
            ->whereDoesntHave('drafts', fn ($q) => $q->whereIn('status', ['pending', 'approved', 'held']))->get() as $lead) {
            try {
                $this->makeDraft($lead, 'followup', $lead->stage === 'Invoice sent' && $lead->paylink_url ? ['paylink' => $lead->paylink_url, 'amount' => (float) $lead->paylink_amount, 'what' => $lead->package === 'Quick Fix' ? 'full payment for Quick Fix' : "50% deposit for {$lead->package}", 'reminder' => true] : []);
                $n++;
            } catch (ClaudeDown $e) {
                Note::alert('high', 'Claude abhi kaam nahi kar raha - follow-ups ruke hain (Claude theek hote hi apne aap). Wajah: '.mb_substr($e->getMessage(), 0, 160));
                break;
            } catch (Throwable $e) {
                Note::alert('normal', "Follow-up nahi likha ({$lead->email}): {$e->getMessage()}", $lead->id);
            }
        }
        return $n;
    }

    // ---------------- 5. Payment ----------------
    public function markPaid(Lead $lead, string $linkId): void
    {
        if ($lead->final_link_id === $linkId) {
            if (! $lead->final_paid_at) { $lead->update(['final_paid_at' => now()]); Note::lead($lead->id, "FINAL PAYMENT \${$lead->final_amount} aaya. Poora paid."); Note::alert('high', "FULLY PAID: {$lead->label()} ne final \${$lead->final_amount} diya.", $lead->id); }
            return;
        }
        if ($lead->paylink_id !== $linkId || $lead->stage === 'Won') return;
        $lead->drafts()->whereIn('status', ['pending', 'approved', 'held'])->update(['status' => 'superseded']);
        $lead->update(['stage' => 'Won', 'won_at' => now(), 'next_followup_at' => null, 'needs_action' => 'welcome']);
        Note::lead($lead->id, "PAID \${$lead->paylink_amount} (Razorpay $linkId)");
        Note::alert('high', "PAID: {$lead->label()} ne \${$lead->paylink_amount} diya. Welcome email likha ja raha hai.", $lead->id);
    }

    /** Webhook ke alawa safety ke liye har 15 min check */
    public function checkPayments(): int
    {
        if (! Razorpay::ready() || time() - (int) Kv::get('last_pay_check', 0) < 900) return 0;
        Kv::set('last_pay_check', time());
        $n = 0;
        foreach (Lead::where(fn ($q) => $q->whereNotNull('paylink_id')->where('stage', '!=', 'Won'))->orWhere(fn ($q) => $q->whereNotNull('final_link_id')->whereNull('final_paid_at'))->get() as $lead) {
            foreach (array_filter([$lead->stage !== 'Won' ? $lead->paylink_id : null, ! $lead->final_paid_at ? $lead->final_link_id : null]) as $id) {
                try {
                    $l = $this->rzp->getLink($id);
                    if (($l['status'] ?? '') === 'paid') { $this->markPaid($lead->fresh(), $id); $n++; }
                    elseif (in_array($l['status'] ?? '', ['expired', 'cancelled'], true) && $id === $lead->paylink_id) {
                        $lead->update(['paylink_id' => null, 'paylink_url' => null]);
                        Note::alert('high', "{$lead->label()} ka payment link {$l['status']} ho gaya bina payment. Faisla: khud follow up, ya package dobara set karke naya invoice.", $lead->id);
                    }
                } catch (Throwable $e) { Note::alert('normal', "Razorpay check fail: {$e->getMessage()}", $lead->id); }
            }
        }
        return $n;
    }

    public function finalInvoice(Lead $lead): void
    {
        if ($lead->stage !== 'Won' || ! $lead->quoted_amount) throw new \RuntimeException('Sirf Won deal jiska package daam ho');
        $amount = (float) round($lead->quoted_amount - ($lead->paylink_amount ?: 0));
        if (! ($amount > 0)) throw new \RuntimeException('Kuch baaki nahi');
        if (! $lead->final_link_id) {
            $l = $this->rzp->createLink($amount, "HeadFord Interactive - {$lead->package} - final payment at launch", $lead->id, $lead->name, $lead->email);
            $lead->update(['final_link_id' => $l['id'], 'final_link_url' => $l['short_url'], 'final_amount' => $amount]);
        }
        $this->makeDraft($lead->fresh(), 'invoice', ['paylink' => $lead->fresh()->final_link_url, 'amount' => $amount, 'what' => "final payment for {$lead->package}, due at launch", 'final' => true, 'meta' => ['final' => true]]);
    }

    // ---------------- 6. Yaad dilana ----------------
    public function remindWaiting(): int
    {
        $old = Draft::whereIn('status', ['pending', 'held'])->where('created_at', '<=', now()->subHours(6))->with('lead')->get();
        if ($old->isEmpty() || time() - (int) Kv::get('waiting_reminder_at', 0) < 21600) return $old->count();
        Kv::set('waiting_reminder_at', time());
        Alert::where('text', 'like', 'Reminder:%')->update(['done' => true]);
        Note::alert('high', "Reminder: {$old->count()} email 6+ ghante se aapke OK ka intezaar kar rahe ({$old->take(5)->map(fn ($d) => $d->lead->label())->implode(', ')}). Leads thandi ho rahi hain.");
        return $old->count();
    }

    /** Test se live: rehearsal ki leads ko alag kar do, taaki kisi asli aadmi ko test email kabhi na jaye */
    public function switchModeIfNeeded(): void
    {
        $mode = config('sales.mode');
        if (Kv::get('mode') === $mode) return;
        if (Kv::get('mode') === 'test' && $mode === 'live') {
            foreach (Lead::where('stage', '!=', 'Archived (test)')->get() as $l) {
                $l->drafts()->whereIn('status', ['pending', 'approved', 'held'])->update(['status' => 'superseded']);
                $l->update(['stage' => 'Archived (test)', 'needs_action' => null, 'next_followup_at' => null, 'email' => "archived-test-{$l->id}@headford.local", 'notes' => array_merge($l->notes ?? [], ['test_email' => $l->email])]);
            }
            Note::alert('high', 'LIVE mode shuru. Rehearsal ki saari leads "Archived (test)" mein daal di; unhe kabhi email nahi jayega.');
        }
        Kv::set('mode', $mode);
        Kv::set('mode_started_at', now()->toIso8601String()); // isse purane email kabhi jawab nahi paayenge
    }

    // ---------------- 5 minute ka check ----------------
    public function tick(string $why = 'timer'): array
    {
        // Ek waqt mein ek hi check (cron + "Check now" saath chale to email dobara na jaye)
        $lock = \Illuminate\Support\Facades\Cache::lock('sales-tick', 900);
        if (! $lock->get()) return ['skipped' => 'doosra check chal raha hai'];
        try { return $this->runTick($why); } finally { $lock->release(); }
    }

    private function runTick(string $why): array
    {
        $this->switchModeIfNeeded();
        $res = [];
        foreach (['sender' => fn () => $this->bridge->pull(), 'waiting' => fn () => $this->remindWaiting(), 'inbox' => fn () => $this->pullInboxes(), 'sent' => fn () => $this->pullSent(),
            'write' => fn () => $this->writePending(), 'send' => fn () => $this->sendApproved(), 'followups' => fn () => $this->followups(),
            'payments' => fn () => $this->checkPayments(), 'learn' => fn () => app(Learner::class)->harvest(), 'lifecycle' => fn () => $this->lifecycle(), 'send2' => fn () => $this->sendApproved(), 'owner' => fn () => app(OwnerMail::class)->run()] as $k => $fn) {
            try { $res[$k] = $fn(); }
            catch (Throwable $e) { $res[$k] = 'ERROR '.$e->getMessage(); Note::alert(in_array($k, ['inbox', 'sender'], true) ? 'high' : 'normal', "Step \"$k\" fail: ".mb_substr($e->getMessage(), 0, 300)); }
        }
        Kv::set('last_tick', now()->toIso8601String());
        Kv::set('last_tick_result', json_encode($res));
        Log::info("sales tick ($why)", $res);
        return $res;
    }
}
