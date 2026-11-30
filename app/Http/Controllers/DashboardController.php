<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Draft;
use App\Models\Lead;
use App\Models\Mailbox;
use App\Models\TestMail;
use App\Services\Claude;
use App\Services\GmailMailPort;
use App\Services\Kv;
use App\Services\MailPort;
use App\Services\Manager;
use App\Services\Note;
use App\Services\OwnerMail;
use App\Services\Razorpay;
use App\Services\SenderBridge;
use App\Services\TestMailPort;
use App\Services\Text;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    const STAGES = ['New', 'Replied', 'Audit sent', 'Proposal sent', 'Negotiation', 'Invoice sent', 'Won', 'On hold', 'Not now', 'Lost', 'Unsubscribed'];

    // ---------- Login: password + (live mein) aapke Gmail par code ----------
    public function loginForm(Request $r) { return view('login', ['step' => $r->session()->get('pw_ok') ? 'code' : 'password']); }

    public function login(Request $r, MailPort $mail)
    {
        $ip = 'login:'.$r->ip();
        if (Cache::get($ip, 0) >= 5) return back()->with('msg', '5 galat koshish. 15 minute baad.');
        if ($r->session()->get('pw_ok')) {
            $code = $r->session()->get('login_code');
            if ((int) $r->session()->get('login_code_at') < time() - 600) { $r->session()->forget(['pw_ok', 'login_code']); return redirect('/login')->with('msg', 'Code purana ho gaya (10 min). Dobara password daalo.'); }
            if ($code && hash_equals((string) $code, trim((string) $r->input('code')))) {
                $r->session()->forget(['pw_ok', 'login_code']); $r->session()->regenerate(); $r->session()->put('hs_ok', true);
                return redirect('/');
            }
            Cache::put($ip, Cache::get($ip, 0) + 1, 900);
            return back()->with('msg', 'Code galat');
        }
        $pw = (string) config('sales.dashboard_password');
        if (strlen($pw) < 10 || ! hash_equals($pw, (string) $r->input('password'))) {
            Cache::put($ip, Cache::get($ip, 0) + 1, 900);
            return back()->with('msg', 'Password galat');
        }
        $alertsConnected = config('sales.mode') === 'live' && (GmailMailPort::serviceAccount() || Mailbox::where('email', strtolower(config('sales.alerts_mailbox')))->whereNotNull('refresh_token')->exists());
        if (! $alertsConnected) { $r->session()->regenerate(); $r->session()->put('hs_ok', true); return redirect('/'); }
        $code = (string) random_int(100000, 999999);
        try {
            $mail->send(OwnerMail::sender(), ['fromName' => config('sales.alerts_name'), 'to' => config('sales.owner_email'), 'subject' => "Sales dashboard login code: $code",
                'text' => "Aapka login code: $code (10 minute chalega; agar aapne login nahi kiya to password badlo)", 'html' => "<p>Aapka login code: <b>$code</b> (10 minute chalega)</p><p>Agar aapne login nahi kiya to dashboard password badlo.</p>"]);
        } catch (\Throwable $e) {
            // Gmail kaam nahi kar raha: aap bahar na atko - sirf password se andar, aur yeh khatra alert mein
            Note::alert('high', 'Login code email nahi gaya ('.mb_substr($e->getMessage(), 0, 120).'). Sirf password se login hua - Gmail jaanch karo.');
            $r->session()->regenerate(); $r->session()->put('hs_ok', true);
            return redirect('/')->with('msg', 'Login code email nahi ja paya - sirf password se andar. Mailbox jaanch karo.');
        }
        $r->session()->put('pw_ok', true); $r->session()->put('login_code', $code); $r->session()->put('login_code_at', time());
        return redirect('/login')->with('msg', 'Code '.config('sales.owner_email').' par bheja');
    }

    public function logout(Request $r) { $r->session()->flush(); return redirect('/login'); }

    // ---------- Home ----------
    public function home()
    {
        $last = Kv::get('last_tick');
        $mode = config('sales.mode');
        $boxes = collect(GmailMailPort::allowlist())->map(fn ($b) => ['email' => $b, 'ok' => GmailMailPort::serviceAccount() ? ! Mailbox::where('email', $b)->whereNotNull('last_error')->exists() : Mailbox::where('email', $b)->whereNotNull('refresh_token')->exists()]);
        $health = [
            ['Aakhri check', $last ? \Carbon\Carbon::parse($last)->diffForHumans() : 'kabhi nahi', $last && \Carbon\Carbon::parse($last)->gt(now()->subMinutes(15)) ? 'ok' : 'bad'],
            ['Mailboxes', $mode === 'test' ? 'test mode (nakli)' : $boxes->where('ok', true)->count().'/'.$boxes->count().' jude', $mode === 'test' || $boxes->every('ok') ? 'ok' : 'bad'],
            ['Claude (Opus)', app(Claude::class)->callsToday().' / '.config('sales.claude_max_calls_per_day').' aaj', config('sales.claude_key') ? 'ok' : 'bad'],
            ['Cold sender', SenderBridge::enabled() ? 'juda · aakhri sync '.(Kv::get('sender_last_ok') ? \Carbon\Carbon::parse(Kv::get('sender_last_ok'))->diffForHumans() : 'kabhi nahi') : 'jodna baaki', SenderBridge::enabled() ? 'ok' : 'warn'],
            ['Razorpay', Razorpay::ready() ? (Razorpay::isTest() ? 'test keys' : 'LIVE keys') : 'keys nahi', Razorpay::ready() ? 'ok' : 'warn'],
        ];
        $counts = Lead::select('stage', DB::raw('count(*) n'))->groupBy('stage')->pluck('n', 'stage');
        return view('home', [
            'health' => $health, 'counts' => $counts, 'stages' => self::STAGES,
            'alerts' => Alert::where('done', false)->orderByRaw("level='high' desc")->latest('id')->limit(40)->get(),
            'drafts' => Draft::whereIn('status', ['pending', 'held'])->with('lead')->orderBy('id')->get(),
            'leads' => Lead::where('stage', '!=', 'Archived (test)')->latest('updated_at')->limit(300)->get(),
            'won' => Lead::where('stage', 'Won')->selectRaw('count(*) n, coalesce(sum(quoted_amount),0) v')->first(),
            'open' => Lead::whereIn('stage', ['Proposal sent', 'Negotiation', 'Invoice sent'])->sum('quoted_amount'),
        ]);
    }

    public function lead(Lead $lead)
    {
        return view('lead', ['l' => $lead, 'stages' => self::STAGES, 'msgs' => $lead->messages()->get(),
            'drafts' => $lead->drafts()->whereIn('status', ['pending', 'held', 'approved'])->get(), 'audit' => $lead->latestAudit(),
            'timeline' => DB::table('timeline')->where('lead_id', $lead->id)->latest('id')->limit(60)->get()]);
    }

    // ---------- Actions ----------
    public function alertDone(Alert $alert) { $alert->update(['done' => true]); return back(); }

    public function approve(Draft $draft) { if (in_array($draft->status, ['pending', 'held'], true)) $draft->update(['status' => 'approved']); return back()->with('msg', 'Approve ho gaya - natural time par jayega'); }

    public function reject(Draft $draft)
    {
        $draft->update(['status' => 'rejected']); $draft->lead->update(['needs_action' => 'owner']);
        Note::lead($draft->lead_id, 'Owner ne draft reject kiya; owner ka intezaar');
        return back();
    }

    public function rewrite(Draft $draft)
    {
        $draft->update(['status' => 'rejected']);
        $draft->lead->update(['needs_action' => $draft->kind === 'weekly' ? 'owner' : ($draft->kind === 'invoice' && ! empty($draft->meta['final']) ? 'owner' : $draft->kind)]);
        return back()->with('msg', 'Dobara likha jayega (agle check par)');
    }

    public function edit(Request $r, Draft $draft)
    {
        $meta = $draft->meta ?: [];
        if (empty($meta['orig_html'])) $meta['orig_html'] = $draft->html; // dimaag aapke badlav se seekhta hai
        $draft->update(['subject' => $r->input('subject'), 'html' => $r->input('html'), 'text' => Text::htmlToText($r->input('html')), 'status' => 'approved', 'qa_notes' => 'owner ne edit kiya', 'meta' => $meta]);
        return back()->with('msg', 'Edit save + approve');
    }

    public function update(Request $r, Lead $lead, Manager $m)
    {
        $u = [];
        if ($r->filled('stage') && in_array($r->input('stage'), self::STAGES, true)) $u['stage'] = $r->input('stage');
        if ($r->filled('package')) { [$n, $p] = explode('|', $r->input('package')); $u['package'] = $n; $u['quoted_amount'] = (float) ($r->input('price') ?: $p); }
        elseif ((float) $r->input('price') > 0) $u['quoted_amount'] = (float) $r->input('price');
        if ($r->input('approve') !== null && $r->input('approve') !== '') $u['approve_required'] = (bool) $r->input('approve');
        if (isset($u['quoted_amount']) && $lead->paylink_id && $lead->stage !== 'Won') $u += ['paylink_id' => null, 'paylink_url' => null, 'paylink_amount' => null];
        if (in_array($u['stage'] ?? '', ['Won', 'Lost', 'Unsubscribed', 'Not now', 'On hold'], true)) $u['next_followup_at'] = null;
        if (($u['stage'] ?? '') === 'On hold') $u['needs_action'] = null;
        if (in_array($u['stage'] ?? '', ['Lost', 'Unsubscribed', 'Not now', 'On hold'], true)) { // band ki to jaane wale drafts bhi ruk jaayein
            $lead->drafts()->whereIn('status', ['pending', 'approved', 'held'])->update(['status' => 'superseded']); $u['needs_action'] = null;
        }
        if (($u['stage'] ?? '') === 'Won' && ! $lead->won_at) $u['won_at'] = now();
        if ($lead->needs_action === 'owner' && isset($u['quoted_amount']) && in_array($lead->stage, ['Proposal sent', 'Negotiation'], true)) $u['needs_action'] = 'invoice';
        $lead->update($u);
        Note::lead($lead->id, 'Owner ne badla: '.json_encode($u));
        return back()->with('msg', 'Save');
    }

    public function finalInvoice(Lead $lead, Manager $m)
    {
        try { $m->finalInvoice($lead); return back()->with('msg', 'Final invoice draft bana - approve karo'); }
        catch (\Throwable $e) { return back()->with('msg', 'Nahi bana: '.$e->getMessage()); }
    }

    public function checkNow(Manager $m) { $m->tick('manual'); return back()->with('msg', 'Check ho gaya'); }

    // ---------- Mailboxes ----------
    // ---------------- Dimaag (seekhne ka system) ----------------
    public function brain()
    {
        $stats = collect(json_decode((string) Kv::get('technique_stats'), true) ?: [])->sortByDesc('used')->values();
        return view('brain', ['proposed' => \App\Models\Lesson::where('status', 'proposed')->latest('id')->get(),
            'active' => \App\Models\Lesson::where('status', 'active')->orderBy('topic')->get(),
            'cases' => \App\Models\SalesCase::count(), 'outcomes' => \App\Models\SalesCase::selectRaw('outcome, count(*) n')->groupBy('outcome')->pluck('n', 'outcome'),
            'stats' => $stats, 'last' => json_decode((string) Kv::get('learn_last'), true), 'topics' => \App\Models\Lesson::TOPICS]);
    }

    public function lesson(\App\Models\Lesson $lesson, string $act)
    {
        $lesson->update(['status' => ['approve' => 'active', 'reject' => 'rejected', 'retire' => 'retired'][$act], 'decided_at' => now()]);
        \App\Services\Brain::reset();
        return back()->with('msg', ['approve' => 'Sabak chalu - agle email se use hoga', 'reject' => 'Sabak hataya', 'retire' => 'Sabak band'][$act]);
    }

    public function brainAdd(Request $r)
    {
        $r->validate(['topic' => 'required|in:'.implode(',', array_keys(\App\Models\Lesson::TOPICS)), 'text' => 'required|min:15|max:600']);
        \App\Models\Lesson::create(['topic' => $r->input('topic'), 'text' => trim($r->input('text')), 'evidence' => 'Owner ne khud likha', 'source' => 'owner', 'status' => 'active', 'decided_at' => now()]);
        \App\Services\Brain::reset();
        return back()->with('msg', 'Aapka sabak chalu');
    }

    public function mailboxes()
    {
        return view('mailboxes', ['sa' => GmailMailPort::serviceAccount()['client_email'] ?? null, 'boxes' => collect(GmailMailPort::allowlist())->map(fn ($b) => ['email' => $b, 'row' => Mailbox::where('email', $b)->first()])]);
    }

    // ---------- Test mode: nakli inbox ----------
    public function testInbox()
    {
        abort_unless(config('sales.mode') === 'test', 404);
        return view('testinbox', ['mails' => TestMail::latest('id')->limit(100)->get()]);
    }

    public function testLead(Request $r)
    {
        abort_unless(config('sales.mode') === 'test', 404);
        $to = Manager::mailboxOf($r->input('to') === 'vijay' ? 'vijay' : 'mark');
        $lead = Lead::where('email', strtolower($r->input('from')))->first();
        TestMailPort::inbound($to, $r->input('from'), (string) $r->input('name'), (string) $r->input('subject'), (string) $r->input('body'), [], $lead?->thread_id);
        return back()->with('msg', 'Nakli email inbox mein. "Check now" dabao.');
    }
}
