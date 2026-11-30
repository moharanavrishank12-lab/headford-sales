<?php

namespace App\Services;

/** Har email bhejne se pehle niyam-check. Koi token nahi. */
class Qa
{
    // Naye daam (Nov 2026): Quick Fix 490, Starter 790 (2 x 395), Growth 1950, Rebuild 3900, Custom 6500+, Store Care 299, Growth Care 699, Ads 499, add-on 150, $40/ghanta
    const PRICE_LIST = [490, 790, 395, 1950, 3900, 6500, 299, 699, 499, 150, 40];

    const NEVER_SAY = ['/\b25\s*(\+\s*)?years\b/i', '/\b15\s*years\b/i', '/10,?000\+?\s*websites/i', '/3,?000\+?\s*(shopify\s*)?stores/i',
        '/\btechmart\b/i', '/\bsanta clara\b/i', '/guarantee(d)?\s+\d+\s*%/i', '/first page in \d+/i', '/\b40-120\s*%/i',
        '/we can negotiate/i', '/special approval/i', "/it'?s definitely not the price/i", '/hope you (are )?doing well/i',
        '/\s!/', '/\bas discussed\b/i', '/\bbest buddies\b/i', '/pays for itself/i', '/\bsynergy\b/i', '/\bleverage\b/i', '/cutting-edge/i', '/hope this email finds you/i'];

    const AI_TELLS = ['/\x{2014}/u', '/great question/i', '/\bcertainly\b/i', '/\babsolutely\b/i', "/i'?d be (happy|glad) to/i", '/i hope this helps/i', '/feel free to/i',
        "/don'?t hesitate/i", "/in today'?s/i", '/\bdelve/i', '/\bseamless/i', '/\brobust\b/i', '/\belevate/i', '/\bunlock/i', '/game[- ]changer/i', '/\btailored\b/i',
        '/\bcomprehensive\b/i', '/\bstreamline/i', '/rest assured/i', '/let me know if you have any (other )?questions/i', '/\bjourney\b/i', '/\blandscape\b/i',
        '/as an ai/i', '/\bautomated\b/i', '/our (tool|scanner|program|software) (found|flagged)/i'];

    const DISCOUNT = ["/(we|i) (can|could|will|'ll) (offer|do|give|knock)[^.]{0,50}(discount|% off|off the (price|total|project))/i",
        '/(discount|% off|reduced price|special price|lower price) (on|for|off) (the |our |this |your )?(package|project|price|proposal|fix|rebuild|quote)/i', '/\bdiscounted\b/i'];

    const ATTACH = ['/\battached\b/i', '/\battachment\b/i', '/\bpdf\b/i', '/\bloom\b/i', '/please find (the )?(enclosed|attached)/i'];

    const CALL_PUSH = ['/give (me|us) a call/i', '/jump on a (quick )?call/i', '/hop on a (quick )?call/i', '/call me at/i', '/phone call/i', '/\+?\d[\d\s().-]{8,}\d/'];

    public static function amounts(string $text): array
    {
        preg_match_all('/\$\s?(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?/', $text, $m, PREG_SET_ORDER);
        return array_map(fn ($x) => (float) (str_replace(',', '', $x[1]).(isset($x[2]) && $x[2] !== '' ? '.'.$x[2] : '')), $m);
    }

    public static function check(string $html, array $ctx = [], ?string $needsOwner = null): array
    {
        $p = [];
        $text = Text::htmlToText($html);
        if (mb_strlen($text) < 40) $p[] = 'Email body is empty or too short';
        foreach (self::NEVER_SAY as $re) if (preg_match($re, $text)) $p[] = "Uses a never-say phrase ($re)";
        foreach (self::AI_TELLS as $re) if (preg_match($re, $text)) $p[] = "Sounds like AI/template ($re); rewrite in a natural human voice";
        foreach (self::DISCOUNT as $re) if (preg_match($re, $text)) $p[] = "Offers a discount ($re); we never discount, shrink scope instead";
        foreach (self::ATTACH as $re) if (preg_match($re, $text)) $p[] = "Mentions an attachment/PDF/Loom ($re)";
        if (empty($ctx['leadAskedCall'])) foreach (self::CALL_PUSH as $re) if (preg_match($re, $text)) $p[] = "Pushes a phone call or shows a phone number ($re)";
        if (preg_match('/<img|<script|<iframe|<form|<object|<embed|\son\w+\s*=|javascript:/i', $html)) $p[] = 'Contains images, scripts or active code';

        $review = [];
        $near = function (float $a, array $list): bool {
            foreach ($list as $x) if (abs($x - $a) < 0.01 || ($a >= 100 && abs($x - $a) / $a < 0.02)) return true;
            return false;
        };
        $ours = array_map(fn ($n) => round((float) $n, 2), array_merge(self::PRICE_LIST, $ctx['allowedAmounts'] ?? []));
        $leads = array_map(fn ($n) => round((float) $n, 2), $ctx['leadAmounts'] ?? []);
        foreach (self::amounts($text) as $a) {
            if ($near($a, $ours)) continue;
            // Lead ka apna likha amount (jaise "$500 budget"): theek ho sakta hai, par kahin hum uske daam par haan to nahi keh rahe - aap dekho
            if ($near($a, $leads)) { $review[] = "Email mein lead ka bataya amount \${$a} hai - check karo ki hum us daam par haan nahi keh rahe"; continue; }
            $p[] = "Dollar amount \${$a} is not on the price list or in the lead's own numbers";
        }
        // Links: har tarah ke href (", ', bina quote) + text mein likhe URL
        preg_match_all('/href\s*=\s*["\']?([^"\'\s>]+)/i', $html, $lm);
        $allowedLinks = $ctx['allowedLinks'] ?? [];
        $host = fn ($u) => preg_replace('#^www\.#', '', strtolower((string) parse_url(preg_match('#^https?://#i', $u) ? $u : "https://$u", PHP_URL_HOST)));
        $allowedHosts = array_filter(array_unique(array_map($host, $allowedLinks)));
        foreach ($lm[1] as $url) {
            $ok = preg_match('#^https?://#i', $url) && in_array($host($url), $allowedHosts, true);
            if (! $ok) $p[] = "Link not allowed: $url";
        }
        preg_match_all('#\b(?:https?://|www\.)[^\s<>"\')]+#i', $text, $um);
        $site = strtolower(preg_replace('#^www\.#', '', (string) ($ctx['leadSite'] ?? '')));
        foreach ($um[0] as $url) {
            $u = strtolower(rtrim($url, '.,;:!?'));
            $h = $host($u);
            $ok = in_array($h, $allowedHosts, true);
            if ($site && ($h === $site || str_ends_with($h, ".$site"))) $ok = true; // unki apni website ka zikr theek
            if (! $ok) $p[] = "Web address not allowed in the email: $u";
        }
        $kind = $ctx['kind'] ?? 'reply';
        $words = count(preg_split('/\s+/', $text));
        $max = ['handoff' => 450, 'proposal' => 520, 'audit' => 600, 'invoice' => 220, 'welcome' => 260, 'weekly' => 260, 'close' => 120, 'followup' => 170, 'reply' => 300, 'meet' => 320, 'upsell' => 200, 'reengage' => 150][$kind] ?? 300;
        if ($words > $max) $p[] = "Too long: $words words (max $max for $kind)";
        $q = substr_count($text, '?');
        $maxQ = in_array($kind, ['reply', 'audit', 'handoff'], true) ? 3 : 2;
        if ($q > $maxQ) $p[] = "Too many questions ($q); one email, one ask";
        if (preg_match('/\[(name|store|price|date|client|bracket)[^\]]*\]/i', $text)) $p[] = 'Template placeholder left in the email';
        // System khud signature lagata hai: Claude ne bhi "Best, Mark" likh diya to do baar sign-off (bot jaisa)
        $tail = mb_strtolower(implode("\n", array_slice(array_values(array_filter(array_map('trim', explode("\n", $text)), 'strlen')), -2)));
        if (preg_match('/^(best|thanks|cheers|regards|warm regards|kind regards|sincerely|talk soon|all the best)\b[,!.]*$/m', $tail)) $p[] = 'Ends with a sign-off; the system adds the sign-off and signature, remove it';
        foreach ($ctx['names'] ?? [] as $nm) if ($nm && preg_match('/^'.preg_quote(mb_strtolower($nm), '/').'\b/m', $tail)) $p[] = 'Ends with a name; the system adds the signature, remove it';
        if ($needsOwner) $p[] = 'Writer says the owner must confirm: '.$needsOwner;

        return ['ok' => ! $p, 'problems' => array_values(array_unique($p)), 'review' => array_values(array_unique($review))];
    }
}
