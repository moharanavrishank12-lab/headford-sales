<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Message;
use Illuminate\Support\Facades\Http;

/**
 * Cloud sender (cold email) -> Sales Manager. Sender ke /api/sync se "positive" aur baad ke "reply" events.
 * Lead number odd = Vijay, even = Mark. Sender ka data sirf padha jata hai.
 */
class SenderBridge
{
    public static function enabled(): bool { return (bool) (config('sales.sender_url') && config('sales.sender_token')); }

    public function pull(): array
    {
        if (! self::enabled()) return ['skipped' => 'sender not configured'];
        $since = (int) Kv::get('sender_since', 0);
        $r = Http::withToken(config('sales.sender_token'))->withHeaders(['X-Api-Token' => config('sales.sender_token')])->timeout(30)
            ->get(rtrim(config('sales.sender_url'), '/').'/api/sync', ['since' => $since]);
        if (! $r->ok()) {
            Note::alert('high', 'Cloud sender se leads nahi aa rahi: HTTP '.$r->status().'. Positive replies sender par ruki hain.');
            return ['error' => $r->status()];
        }
        Kv::set('sender_last_ok', now()->toIso8601String());
        $n = ['positive' => 0, 'reply' => 0];
        foreach ($r->json('events') ?? [] as $ev) {
            $d = is_array($ev['detail'] ?? null) ? $ev['detail'] : (json_decode((string) ($ev['detail'] ?? ''), true) ?: []);
            $type = $ev['type'] ?? '';
            if ($type === 'positive') { $this->positive($ev, $d) && $n['positive']++; }
            elseif ($type === 'reply') { $this->laterReply($ev, $d) && $n['reply']++; }
            elseif ($type === 'review') { $this->laterReply($ev, $d + ['class' => 'UNCLEAR']) && $n['reply']++; } // sender samajh nahi paya - hamari lead ho to aap dekho
            Kv::set('sender_since', (int) $ev['id']);
        }
        return $n;
    }

    private function positive(array $ev, array $d): bool
    {
        $no = (int) ($d['lead_no'] ?? 0);
        $email = strtolower(trim((string) ($d['from'] ?? '')));
        if (! $no || ! filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
        // Mode shuru hone se pehle ki purani positive leads nahi (unhe pehle wala system / PC sambhal chuka)
        $since = Kv::get('mode_started_at');
        if ($since && ! empty($ev['created_at']) && \Carbon\Carbon::parse($ev['created_at'])->lt(\Carbon\Carbon::parse($since))) return false;
        if (Lead::where('sender_lead_no', $no)->exists() || Lead::where('email', $email)->exists()) {
            if ($id = Lead::where('sender_lead_no', $no)->orWhere('email', $email)->value('id')) Note::lead($id, "Sender lead #$no pehle se Sales Manager mein");
            return false;
        }
        $owner = $no % 2 === 1 ? config('sales.odd_owner') : config('sales.even_owner');
        $domain = strtolower((string) ($ev['domain'] ?? ''));
        $approve = Manager::liveLeadCount() < config('sales.approve_first_n_leads');
        $lead = Lead::create([
            'email' => $email, 'name' => $d['first_name'] ?? null, 'website' => $d['website'] ?? ($domain ?: null),
            'store' => $d['company'] ?? ($domain ? explode('.', $domain)[0] : null), 'owner' => $owner, 'stage' => 'New',
            'needs_action' => 'handoff', 'approve_required' => $approve, 'sender_lead_no' => $no,
            'aov' => isset($d['aov']) && is_numeric($d['aov']) ? $d['aov'] : null,
            'thread_subject' => preg_replace('/^(re|fwd?):\s*/i', '', (string) ($d['subject'] ?? ($domain ?: 'your store'))),
            'last_in_at' => $ev['created_at'] ?? now(), 'notes' => ['source' => "Sender lead #$no", 'class' => $d['class'] ?? null, 'summary' => $d['summary'] ?? null, 'cold_account' => $d['account'] ?? null, 'pc_audit' => $d['audit'] ?? null],
        ]);
        if (! empty($d['cold_email'])) {
            Message::create(['lead_id' => $lead->id, 'direction' => 'out', 'kind' => 'cold', 'mailbox' => $d['account'] ?? 'cold inbox', 'subject' => $d['subject'] ?? '', 'text' => $d['cold_email'], 'at' => now()->subDays(3)]);
        }
        Message::create(['lead_id' => $lead->id, 'direction' => 'in', 'kind' => 'reply', 'mailbox' => $d['account'] ?? 'cold inbox', 'subject' => $d['subject'] ?? '', 'text' => (string) ($d['reply'] ?? $d['summary'] ?? ''), 'at' => $ev['created_at'] ?? now()]);
        Note::lead($lead->id, "Cold email se positive lead #$no ({$d['class']}: ".($d['summary'] ?? '').") -> ".config("sales.consultants.$owner.name").($approve ? ' - approval required' : ''));
        return true;
    }

    /** Lead ne dobara purane cold thread par likha: usi lead mein jodo */
    private function laterReply(array $ev, array $d): bool
    {
        $email = strtolower((string) ($d['from'] ?? ''));
        $lead = $email ? Lead::where('email', $email)->first() : null;
        if (! $lead || $lead->stage === 'Archived (test)') return false;
        $text = (string) ($d['reply'] ?? '');
        $cls = strtoupper((string) ($d['class'] ?? ''));
        // Reply-all: yahi jawab Mark/Vijay ke inbox mein pehle hi aa chuka - dobara kaam nahi
        $dup = $lead->messages()->where('direction', 'in')->where('at', '>=', now()->subDays(3))->get()->contains(fn ($x) => Manager::sameText($x->text, $text));
        Message::create(['lead_id' => $lead->id, 'direction' => 'in', 'kind' => 'reply', 'mailbox' => 'cold inbox', 'text' => $text, 'at' => $ev['created_at'] ?? now()]);
        if ($dup) { Note::lead($lead->id, "Cold inbox par wahi jawab ($cls) jo pehle aa chuka - dobara kaam nahi"); return true; }
        if ($cls === 'OUT_OF_OFFICE') { // auto-reply ko jawab nahi
            if ($lead->next_followup_at) $lead->update(['next_followup_at' => $lead->next_followup_at->addDays(3)]);
            Note::lead($lead->id, 'Cold inbox par out-of-office; follow-up 3 din aage');
            return true;
        }
        $lead->drafts()->whereIn('status', ['pending', 'approved', 'held'])->update(['status' => 'superseded']);
        $base = ['last_in_at' => now(), 'next_followup_at' => null, 'followups_sent' => 0];
        if ($cls === 'UNSUBSCRIBE') $lead->update(['stage' => 'Unsubscribed', 'needs_action' => null, 'next_followup_at' => null]);
        elseif ($lead->stage === 'Won' || Manager::isExistingClient($lead->email, $lead->website)) { $lead->update(['needs_action' => 'owner']); Note::alert('high', "{$lead->label()} ne cold inbox par likha: \"".mb_substr($text, 0, 140).'" - khud dekho', $lead->id); }
        elseif ($cls === 'NOT_INTERESTED') $lead->update($base + ['needs_action' => 'close', 'stage' => 'Lost']);
        elseif ($cls === 'NOT_NOW') $lead->update($base + ['needs_action' => 'close', 'stage' => 'Not now']);
        elseif ($cls === 'WRONG_PERSON') { $lead->update($base + ['needs_action' => 'owner']); Note::alert('normal', "{$lead->label()}: \"galat aadmi\" jawab aaya - dekh lo kisko likhna hai", $lead->id); }
        else $lead->update($base + ['needs_action' => 'reply'] + ($cls === 'UNCLEAR' ? ['review_next' => true] : []));
        Note::lead($lead->id, "Cold inbox par naya reply ($cls)");
        return true;
    }
}
