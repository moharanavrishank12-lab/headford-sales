<?php

namespace App\Services;

class Text
{
    public static function htmlToText(?string $html): string
    {
        $s = (string) $html;
        $s = preg_replace('#<(script|style)[\s\S]*?</\1>#i', ' ', $s);
        $s = preg_replace('#<br\s*/?>#i', "\n", $s);
        $s = preg_replace('#</(p|div|li|tr|h\d)>#i', "\n", $s);
        $s = preg_replace('#<li[^>]*>#i', '- ', $s);
        $s = strip_tags($s);
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = preg_replace("/[ \t\x{00A0}]+/u", ' ', $s);
        $s = preg_replace("/\n\s*\n\s*\n+/", "\n\n", $s);
        return trim($s);
    }

    /** Reply mein se sirf naya hissa (purana quote hatao) */
    public static function newest(?string $text): string
    {
        $out = [];
        foreach (preg_split('/\r?\n/', (string) $text) as $l) {
            $t = trim($l);
            if (preg_match('/^\s*>/', $l) || preg_match('/^On .+wrote:\s*$/i', $t) || preg_match('/^-{2,}\s*Original Message/i', $t) || (preg_match('/^From:\s.+/i', $t) && $out)) {
                break;
            }
            $out[] = $l;
        }
        return trim(implode("\n", $out));
    }

    /** Dashboard par email dikhane ke liye: sirf saade tags, koi attribute nahi (sirf <a> ka http/https href) - XSS band */
    public static function safeHtml(?string $html): string
    {
        $s = preg_replace('#<(script|style|iframe|object|embed|svg|math)[\s\S]*?</\1>#i', '', (string) $html);
        $s = strip_tags($s, '<div><p><br><b><strong><i><em><ul><ol><li><a><span><h3><h4><table><tr><td><th><tbody><thead>');
        $s = preg_replace_callback('#<(/?)([a-z0-9]+)([^>]*)>#i', function ($m) {
            if ($m[1] === '' && strtolower($m[2]) === 'a' && preg_match('#href\s*=\s*["\']?(https?://[^"\'\s>]+)#i', $m[3], $h)) {
                return '<a href="'.htmlspecialchars($h[1], ENT_QUOTES).'" rel="noreferrer noopener" target="_blank">';
            }
            return '<'.$m[1].strtolower($m[2]).'>';
        }, $s);
        return $s;
    }

    public static function esc($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

    const FREE_MAIL = ['gmail.com', 'googlemail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'live.com', 'icloud.com', 'me.com', 'aol.com', 'msn.com', 'proton.me', 'protonmail.com', 'ymail.com', 'gmx.com', 'mail.com', 'headford.local', 'example.com'];

    public static function domainOf(string $email): string { return strtolower(substr(strrchr($email, '@') ?: '', 1)); }

    public static function guessWebsite(string $email, string $text): ?string
    {
        preg_match_all('/\b(?:https?:\/\/)?(?:www\.)?([a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|net|org|co|shop|store|us|biz|io|co\.uk|ca|au))\b/i', $text, $m);
        foreach ($m[0] as $u) {
            $u = strtolower(preg_replace('#^https?://#i', '', preg_replace('#^(https?://)?www\.#i', '', $u)));
            if (! preg_match('/headford|shopify\.com|google|gmail|instantly|example\.com/', $u)) {
                return $u;
            }
        }
        $d = self::domainOf($email);
        return $d && ! in_array($d, self::FREE_MAIL, true) ? $d : null;
    }
}
