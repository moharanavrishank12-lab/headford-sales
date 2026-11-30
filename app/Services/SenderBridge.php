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
            if (($ev['type'] ?? '') === 'positive') { $this->positive($ev, $d) && $n['positive']++; }
            elseif (($ev['type'] ?? '') === 'reply') { $this->laterReply($ev, $d) && $n['reply']++; }
            Kv::set('sender_since', (int) $ev['id']);
        }
        return $n;
    }

    private function positive(array $ev, array $d): bool
    {
        $no = (int) ($d['lead_no'] ?? 0);
        $email = strtolower(trim((string) ($d['from'] ?? '')));
        if (! $no || ! filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
        if (Lead::where('sender_lead_no', $no)->exists() || Lead::where('email', $email)->exists()) {
            if ($id = Lead::where('sender_lead_no', $no)->orWhere('email', $email)->value('id')) Note::lead($id, "Sender lead #$no pehle se Sales Manager mein");
            return false;
        }
        $owner = $no % 2 === 1 ? config('sales.odd_owner') : config('sales.even_owner');
        $domain = strtolower((string) ($ev['domain'] ?? ''));
        $approve = Lead::count() < config('sales.approve_first_n_leads');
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
        if (! $lead) return false;
        Message::create(['lead_id' => $lead->id, 'direction' => 'in', 'kind' => 'reply', 'mailbox' => 'cold inbox', 'text' => (string) ($d['reply'] ?? ''), 'at' => $ev['created_at'] ?? now()]);
        $cls = strtoupper((string) ($d['class'] ?? ''));
        $lead->drafts()->whereIn('status', ['pending', 'approved', 'held'])->update(['status' => 'superseded']);
        if ($cls === 'UNSUBSCRIBE') $lead->update(['stage' => 'Unsubscribed', 'needs_action' => null, 'next_followup_at' => null]);
        elseif ($lead->stage === 'Won') { $lead->update(['needs_action' => 'owner']); Note::alert('high', "Client {$lead->label()} ne cold inbox par likha: \"".mb_substr((string) ($d['reply'] ?? ''), 0, 140).'"', $lead->id); }
        else $lead->update(['needs_action' => $cls === 'NOT_INTERESTED' ? 'close' : 'reply', 'last_in_at' => now(), 'next_followup_at' => null, 'followups_sent' => 0] + ($cls === 'NOT_INTERESTED' ? ['stage' => 'Lost'] : []));
        Note::lead($lead->id, "Cold inbox par naya reply ($cls)");
        return true;
    }
}
