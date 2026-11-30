<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Website Auditor: pakke facts program se (bina token), phir Claude shopper ki nazar se judge karta hai */
class Auditor
{
    const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

    public function __construct(private Claude $claude) {}

    /** Sirf internet ki public website: server ke andar ke address (localhost, 10.x, 169.254.x...) kabhi nahi */
    public static function safeUrl(string $url): bool
    {
        $p = parse_url($url);
        if (! in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host']) || ! empty($p['user'])) return false;
        if (isset($p['port']) && ! in_array((int) $p['port'], [80, 443], true)) return false;
        $host = strtolower(trim($p['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) return false;
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (! $ips) return false;
        foreach ($ips as $ip) if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        return true;
    }

    private function fetch(string $url, int $t = 20): array
    {
        if (! self::safeUrl($url)) throw new RuntimeException('Website ka address theek nahi / andar ka address');
        $r = Http::withHeaders(['User-Agent' => self::UA, 'Accept-Language' => 'en-US', 'Cookie' => 'cart_currency=USD; localization=US'])->timeout($t)
            ->withOptions(['allow_redirects' => ['max' => 5, 'protocols' => ['http', 'https'], 'on_redirect' => function ($req, $res, $uri) {
                if (! self::safeUrl((string) $uri)) throw new RuntimeException('Redirect andar ke address par - roka');
            }]])->get($url);
        return ['status' => $r->status(), 'body' => $r->body()];
    }

    public static function base(?string $site): ?string
    {
        $s = trim((string) $site);
        if ($s === '') return null;
        if (! preg_match('#^https?://#i', $s)) $s = 'https://'.$s;
        $p = parse_url($s);
        return isset($p['host']) ? ($p['scheme'] ?? 'https').'://'.$p['host'] : null;
    }

    private static function median(array $a): ?float
    {
        if (! $a) return null;
        sort($a); $n = count($a); $m = intdiv($n, 2);
        return $n % 2 ? $a[$m] : ($a[$m - 1] + $a[$m]) / 2;
    }

    public function facts(string $site): array
    {
        $base = self::base($site) ?? throw new RuntimeException('No valid website');
        $f = ['base' => $base];
        $t0 = microtime(true);
        $home = $this->fetch($base);
        $h = $home['body'];
        $f['home_status'] = $home['status']; $f['home_seconds'] = round(microtime(true) - $t0, 1); $f['home_kb'] = round(strlen($h) / 1024);
        if ($home['status'] >= 400) throw new RuntimeException("Site ne {$home['status']} diya (block ya band)");
        $f['is_shopify'] = (bool) preg_match('/cdn\.shopify\.com|Shopify\.theme|myshopify\.com/i', $h);
        $f['currency'] = preg_match('/Shopify\.currency\s*=\s*\{[^}]*"active"\s*:\s*"([A-Z]{3})"/', $h, $m) || preg_match('/og:price:currency["\'][^>]*content=["\']([A-Z]{3})/i', $h, $m) || preg_match('/"currency(?:Code)?"\s*:\s*"([A-Z]{3})"/', $h, $m) ? strtoupper($m[1]) : 'unknown';
        $f['title'] = preg_match('#<title[^>]*>([\s\S]*?)</title>#i', $h, $m) ? trim(html_entity_decode($m[1])) : '';
        $f['meta_description'] = preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)/i', $h, $m) ? $m[1] : '';
        preg_match_all('/<img\b[^>]*>/i', $h, $imgs);
        $f['images'] = count($imgs[0]);
        $f['images_without_alt'] = count(array_filter($imgs[0], fn ($i) => ! preg_match('/\balt=["\'][^"\']+/i', $i)));
        $f['scripts'] = preg_match_all('/<script\b/i', $h);
        $f['announcement_bar'] = preg_match('/class=["\'][^"\']*announcement[^"\']*["\'][^>]*>([\s\S]{0,600}?)<\/(div|p|section|a)>/i', $h, $m) ? mb_substr(Text::htmlToText($m[1]), 0, 200) : '';
        $f['home_text'] = mb_substr(Text::htmlToText($h), 0, 5000);
        if ($f['is_shopify']) {
            try {
                $j = json_decode($this->fetch("$base/products.json?limit=250")['body'], true);
                $prods = $j['products'] ?? []; $prices = [];
                foreach ($prods as $p) { $v = (float) ($p['variants'][0]['price'] ?? 0); if ($v > 0) $prices[] = $v; }
                $f['product_count_sample'] = count($prods);
                $usd = $f['currency'] === 'USD';
                $f['aov_estimate'] = $usd ? self::median($prices) : null;
                $f['prices_all'] = $usd ? $prices : [];
                $f['price_min'] = $prices ? min($prices) : null; $f['price_max'] = $prices ? max($prices) : null;
                if (! $usd) $f['price_note'] = "Prices on this store are in {$f['currency']}. Do NOT quote them as dollars and do not state a payback number.";
                $f['sample_products'] = array_map(fn ($p) => ['title' => $p['title'] ?? '', 'price' => $p['variants'][0]['price'] ?? null, 'handle' => $p['handle'] ?? ''], array_slice($prods, 0, 8));
                if ($prods) {
                    $pp = Text::htmlToText($this->fetch("$base/products/{$prods[0]['handle']}")['body']);
                    $f['product_page_url'] = "$base/products/{$prods[0]['handle']}";
                    $f['product_page_text'] = mb_substr($pp, 0, 3500);
                    $f['product_page_mentions'] = ['shipping' => (bool) preg_match('/shipping/i', $pp), 'returns' => (bool) preg_match('/return/i', $pp), 'warranty' => (bool) preg_match('/warrant/i', $pp), 'reviews' => (bool) preg_match('/review/i', $pp)];
                }
            } catch (\Throwable $e) { $f['products_error'] = $e->getMessage(); }
        }
        foreach (['/policies/shipping-policy', '/policies/refund-policy'] as $pth) {
            try { $r = $this->fetch($base.$pth, 12); if ($r['status'] === 200) $f[basename($pth)] = mb_substr(Text::htmlToText($r['body']), 0, 1500); } catch (\Throwable $e) {}
        }
        return $f;
    }

    /** @param array|null $pcAudit Lead Manager ka Chrome audit (agar server ko site ne block kiya) */
    public function audit(string $site, string $context = '', ?array $pcAudit = null): array
    {
        try {
            $facts = $this->facts($site);
        } catch (\Throwable $e) {
            if (! $pcAudit) throw $e;
            $facts = ['base' => self::base($site), 'source' => 'Lead Manager Chrome audit (server was blocked)', 'pc_audit' => $pcAudit];
        }
        $static = 'You are the Website Auditor for HeadFord Interactive (Shopify agency). Judge a prospect\'s store the way a US shopper would, and pick what costs this store sales. Use only what the facts show. Quote exact text you saw when useful. Never guess revenue. If the facts are thin, return fewer findings rather than inventing. If facts.currency is not USD, set aov_used to null and never write those prices with a $ sign.'
            ."\n\nAUDIT METHOD:\n".Brain::auditPlaybook().(($al = Brain::learned('audit')) ? "\n\n$al" : '');
        $user = "Lead context: ".($context ?: 'none')."\n\nFACTS (JSON):\n".mb_substr(json_encode($facts), 0, 14000)
            ."\n\nReturn JSON: {\"store_name\": string, \"strength\": \"one genuine strength\", \"findings\": [{\"title\": short, \"detail\": \"what the shopper sees, with the exact page\", \"shopper_thinks\": \"one line\", \"priority\": \"critical|medium|low\", \"quick_win\": true|false}], \"aov_used\": number|null}\nGive 3 to 7 findings, most costly first.";
        return ['facts' => $facts, 'result' => $this->claude->askJson($static, $user, 'audit')];
    }
}
