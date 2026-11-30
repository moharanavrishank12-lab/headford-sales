<?php

namespace App\Services;

class Mime
{
    public static function msgId(string $from): string
    {
        return '<'.bin2hex(random_bytes(12)).'@'.(Text::domainOf($from) ?: 'headford.local').'>';
    }

    private static function hdr(string $s): string
    {
        $s = self::one($s);
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?'.base64_encode($s).'?=' : $s;
    }

    /** Header mein nayi line nahi (lead ke subject se header injection nahi) */
    private static function one(?string $s): string
    {
        return trim(preg_replace('/[\r\n\t]+/', ' ', (string) $s));
    }

    /** RFC 2822 email: text + html (alternative), optional attachments */
    public static function build(array $m): string
    {
        $alt = 'alt_'.bin2hex(random_bytes(8));
        $h = [];
        $nm = ! empty($m['fromName']) ? self::hdr(str_replace('"', '', $m['fromName'])) : '';
        $h[] = 'From: '.($nm !== '' ? (str_starts_with($nm, '=?') ? $nm : '"'.$nm.'"').' <'.self::one($m['from']).'>' : self::one($m['from']));
        $h[] = 'To: '.self::one($m['to']);
        if (! empty($m['cc'])) $h[] = 'Cc: '.self::one(implode(', ', (array) $m['cc']));
        if (! empty($m['bcc'])) $h[] = 'Bcc: '.self::one(implode(', ', (array) $m['bcc']));
        $h[] = 'Subject: '.self::hdr($m['subject']);
        $h[] = 'Date: '.now()->toRfc2822String();
        $h[] = 'Message-ID: '.self::one($m['messageId']);
        if (! empty($m['inReplyTo'])) { $h[] = 'In-Reply-To: '.self::one($m['inReplyTo']); $h[] = 'References: '.self::one($m['references'] ?? $m['inReplyTo']); }
        $h[] = 'MIME-Version: 1.0';
        $altBody = "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($m['text']))
            ."--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($m['html']))."--$alt--\r\n";
        if (empty($m['attachments'])) {
            $h[] = "Content-Type: multipart/alternative; boundary=\"$alt\"";
            return implode("\r\n", $h)."\r\n\r\n".$altBody;
        }
        $mix = 'mix_'.bin2hex(random_bytes(8));
        $h[] = "Content-Type: multipart/mixed; boundary=\"$mix\"";
        $body = "--$mix\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n".$altBody;
        foreach ($m['attachments'] as $a) {
            $body .= "--$mix\r\nContent-Type: text/csv; name=\"{$a['filename']}\"\r\nContent-Disposition: attachment; filename=\"{$a['filename']}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($a['content']));
        }
        return implode("\r\n", $h)."\r\n\r\n".$body."--$mix--\r\n";
    }
}
