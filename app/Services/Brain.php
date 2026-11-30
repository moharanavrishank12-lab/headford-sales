<?php

namespace App\Services;

/** Mark aur Vijay ka brain: style guide + price list + playbook + purane cases (milte-julte cases bina tokens ke dhundhe jaate hain) */
class Brain
{
    private static ?array $c = null;

    private static function read(string $f): string { $p = resource_path('brain/'.$f); return is_file($p) ? file_get_contents($p) : ''; }

    private static function sections(string $md): array
    {
        preg_match_all('/^## (.+)$/m', $md, $m, PREG_OFFSET_CAPTURE);
        $out = [];
        foreach ($m[1] as $i => $x) {
            $start = $m[0][$i][1]; $end = $m[0][$i + 1][1] ?? strlen($md);
            $out[] = ['title' => trim($x[0]), 'body' => substr($md, $start, $end - $start)];
        }
        return $out;
    }

    const STOP = ['the','and','for','you','your','are','was','this','that','with','have','has','not','but','can','will','our','out','all','any','its',"it's",'from','they','them','what','when','who','how','why','would','could','should','there','their','about','just','like','been','were','also','into','more','some','than','then','very','much','need','want','know','get','got','let','one','two','please','thanks','thank','hi','hello','dear','regards','name'];

    public static function tokens(string $s): array
    {
        preg_match_all("/[a-z][a-z0-9']{2,}/", strtolower(preg_replace('/\[[a-z ]+\]/i', ' ', $s)), $m);
        return array_values(array_diff($m[0], self::STOP));
    }

    public static function load(): array
    {
        if (self::$c) return self::$c;
        $mem = [];
        foreach (['case_memory_mark_v2.jsonl' => 'mark', 'case_memory_vijay_v2.jsonl' => 'vijay'] as $f => $who) {
            foreach (preg_split('/\r?\n/', self::read($f)) as $line) {
                $r = json_decode($line, true);
                $ans = $r['we_answered'] ?? $r['vijay_answered'] ?? $r['answer'] ?? '';
                if (! $r || empty($r['lead_said']) || ! $ans) continue;
                $mem[] = ['who' => $who, 'said' => $r['lead_said'], 'answer' => $ans, 'effect' => $r['effect'] ?? $r['result'] ?? '', 'toks' => array_flip(self::tokens($r['lead_said']))];
            }
        }
        // Asli live baatcheet se roz judne wale naye cases (seekhne ka system) - purane 768 ke saath
        try {
            $label = ['won' => 'won the deal', 'replied_yes' => 'lead said yes (moved forward)', 'replied' => 'lead replied', 'no_reply' => 'went silent', 'lost' => 'lost', 'unsubscribed' => 'lost (unsubscribed)'];
            foreach (\App\Models\SalesCase::latest('id')->limit(3000)->get() as $c) {
                $mem[] = ['who' => $c->owner, 'said' => $c->said, 'answer' => $c->answer, 'effect' => ($label[$c->outcome] ?? $c->outcome).($c->owner_edited ? ' (owner-approved wording)' : ''),
                    'toks' => array_flip(self::tokens($c->said)), 'live' => true];
            }
        } catch (\Throwable $e) { /* table abhi nahi bani (pehla deploy) */ }
        $df = [];
        foreach ($mem as $r) foreach ($r['toks'] as $t => $_) $df[$t] = ($df[$t] ?? 0) + 1;
        return self::$c = ['brain' => self::sections(self::read('sales_brain.md')), 'play' => self::sections(self::read('playbook.md')),
            'pricing' => self::read('pricing.md'), 'mem' => $mem, 'df' => $df, 'N' => max(1, count($mem))];
    }

    public static function similarCases(string $owner, string $text, int $k = 4): array
    {
        $b = self::load(); $q = array_unique(self::tokens($text));
        if (! $q) return [];
        $sc = [];
        foreach ($b['mem'] as $i => $r) {
            $s = 0.0;
            foreach ($q as $t) if (isset($r['toks'][$t])) $s += log($b['N'] / ($b['df'][$t] ?? 1));
            if ($s <= 0) continue;
            if ($r['who'] === $owner) $s *= 1.15;
            if (preg_match('/moved forward|won|positive/i', $r['effect'])) $s *= 1.3;
            if (preg_match('/lost|silent|stalled/i', $r['effect'])) $s *= 0.8;
            if (! empty($r['live'])) $s *= 1.2; // hamari apni asli, taaza baatcheet ko thoda zyada wazan
            $sc[] = [$s, $i];
        }
        usort($sc, fn ($a, $c) => $c[0] <=> $a[0]);
        $out = []; $seen = [];
        foreach ($sc as [$s, $i]) {
            $r = $b['mem'][$i]; $key = substr($r['answer'], 0, 60);
            if (isset($seen[$key])) continue;
            $seen[$key] = 1; $out[] = $r;
            if (count($out) >= $k) break;
        }
        return $out;
    }

    public static function reset(): void { self::$c = null; }

    public static function closerPlaybook(): string { return self::read('closer_playbook.md'); }
    public static function auditPlaybook(): string { return self::read('audit_playbook.md'); }

    /** Aapke OK kiye hue sabak (seekhne ka system) - prompt mein jaate hain, HARD RULES hamesha upar */
    public static function learned(string $for = 'writer'): string
    {
        try {
            $q = \App\Models\Lesson::where('status', 'active');
            $for === 'audit' ? $q->where('topic', 'website_audit') : $q->where('topic', '!=', 'website_audit');
            $ls = $q->orderBy('topic')->orderByDesc('id')->limit((int) config('sales.max_active_lessons', 80))->get();
        } catch (\Throwable $e) { return ''; }
        if ($ls->isEmpty()) return '';
        return "LEARNED LESSONS (approved by the owner from our own results and sales study; use the ones that fit this email; HARD RULES win if anything conflicts):\n"
            .$ls->groupBy('topic')->map(fn ($g, $t) => strtoupper((\App\Models\Lesson::TOPICS[$t] ?? $t)).":\n".$g->map(fn ($l) => '- '.$l->text)->implode("\n"))->implode("\n");
    }

    public static function brainFor(string $owner): string
    {
        $other = collect(config('sales.consultants'))->except($owner)->pluck('style')->all();
        return collect(self::load()['brain'])->reject(fn ($s) => collect($other)->contains(fn ($o) => str_starts_with($s['title'], $o)) || preg_match('/^(8|10)\./', $s['title']))
            ->pluck('body')->implode("\n");
    }

    public static function playbookPart(): string
    {
        return substr(collect(self::load()['play'])->filter(fn ($s) => preg_match('/Question library|Objection replies|Follow-up sequences|Proof and risk reversal/i', $s['title']))->pluck('body')->implode("\n"), 0, 15000);
    }

    public static function pricing(): string { return self::load()['pricing']; }

    const HARD_RULES = <<<'T'
HARD RULES (these override everything else, including the playbook):
- Everything is written inside the email body. Never attach or mention a PDF, file, deck or Loom. No attachments.
- Prices, packages and deliverables ONLY from the PRICE LIST below, word for word. Never discount; shrink scope instead. A quoted price never changes.
- Company claims ONLY from "Company facts" in the PRICE LIST. Never say "25 years". Never promise rankings or a % increase.
- Store examples: store names only. Never a client's personal name or contact details (NDA).
- Learn the approach from past cases; never copy a name, price, promise or number from them.
- Email-first. Do not push a phone call. If the lead asks to talk, offer a 15-minute Google Meet AND answer fully by email anyway. Never propose times yourself; write "I'll send two time options shortly" (the owner books it).
- One email, one ask: end with exactly one easy question or step.
- At most one persuasion technique per email (one label, or one Feel-Felt-Found, or one "no" question).
- Payback wording only as "covered by about N orders' worth of sales" (price divided by their average order value).
- Do not write a signature or sign-off name; the system adds the signature.
- If something is unknown (a fact, a date, a price not on the list), do not invent it: write around it.
- "needs_owner" is ONLY for a business decision the owner must make before this email can go: a start date or slot the lead asked for, a discount or custom-scope request, a price not on the list, or a lead who may be an existing client. The audit facts were collected from the live site: trust them and do NOT ask the owner to re-check them. Otherwise leave needs_owner empty.
T;

    const HUMAN_RULES = <<<'T'
WRITE LIKE A REAL PERSON (the lead must never feel this came from a bot, a template or AI):
- Sound like a busy senior consultant typing a quick, thoughtful email in Gmail. Natural, warm, direct. Use contractions (I'm, you're, it's, don't).
- Mirror the lead: match their length, tone and formality. A two-line question gets a short answer, not an essay.
- Refer to something specific they actually wrote, in your own words. Never restate their whole question back to them.
- Vary sentence length. Do not make every paragraph the same shape.
- No AI giveaways: no em dashes, no "Great question", "Certainly", "Absolutely", "I'd be happy to", "I hope this helps", "Feel free to reach out", "Don't hesitate", "In today's", "delve", "seamless", "robust", "elevate", "unlock", "game-changer", "tailored", "comprehensive", "streamline", "Rest assured", "Let me know if you have any questions". No summary paragraph at the end.
- Do not over-format. Bold labels and lists only when there are several separate points the lead needs to scan.
- Never mention that you used a tool, a program, a scan, AI or automation. You looked at their store yourself.
- If the lead sincerely asks whether they are talking to a bot or AI, do not deny it and do not answer it: set "needs_owner" to "Lead asked if this is AI" so the owner replies personally.
T;

    public static function formatRules(string $kind): string
    {
        $base = 'FORMAT: return "html" as simple email HTML, like an email typed in Gmail: one <div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;color:#222"> with <p style="margin:0 0 12px"> paragraphs. No colors, no boxes, no images, no headings, no links except ones given to you. Use "Hi" alone if you do not know their name.';
        return in_array($kind, ['audit', 'proposal', 'handoff'], true)
            ? $base.' For this longer email you may use a few short bold labels and plain <ul>/<ol> lists where the lead needs to scan points. Keep it feeling like a person\'s write-up, not a brochure.'
            : $base.' Plain paragraphs only (at most one short list if they asked several things). Usually 3 to 7 short paragraphs or fewer.';
    }
}
