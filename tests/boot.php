<?php
// Chhota test runner (bina PHPUnit): app boot + sqlite memory DB + nakli Claude/sender/Razorpay/website
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'APP_ENV' => 'testing', 'SALES_MODE' => 'test',
    'CLAUDE_API_KEY' => 'sk-ant-api03-test', 'SENDER_URL' => 'https://sender.test', 'SENDER_API_TOKEN' => 'tok', 'RAZORPAY_KEY_ID' => 'rzp_test_x', 'RAZORPAY_KEY_SECRET' => 'sec',
    'RAZORPAY_WEBHOOK_SECRET' => 'whsec', 'DASHBOARD_PASSWORD' => 'correct-horse-9', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32))] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v; }
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
$GLOBALS['__fails'] = 0; $GLOBALS['__n'] = 0; $GLOBALS['claude_prompts'] = []; $GLOBALS['sender_events'] = []; $GLOBALS['rzp_status'] = 'created';
function ok($cond, $msg) { $GLOBALS['__n']++; if ($cond) { echo "  ok  $msg\n"; } else { $GLOBALS['__fails']++; echo "  FAIL $msg\n"; } }
function done() { echo "\n{$GLOBALS['__n']} checks, {$GLOBALS['__fails']} fail\n"; exit($GLOBALS['__fails'] ? 1 : 0); }

use Illuminate\Support\Facades\Http;
function fakeWorld(): void
{
    Http::fake(function ($req) {
        $url = $req->url();
        if (str_starts_with($url, 'https://api.anthropic.com/')) {
            if (! empty($GLOBALS['claude_down'])) return Http::response(['error' => ['message' => 'Your credit balance is too low to access the Anthropic API.']], 400);
            $user = $req['messages'][0]['content']; $GLOBALS['claude_prompts'][] = $user; $GLOBALS['claude_systems'][] = $req['system'][0]['text'] ?? '';
            $GLOBALS['claude_tools'][] = $req['tools'] ?? null;
            if (! empty($req['tools']) && ! empty($GLOBALS['tools_fail'])) return Http::response(['error' => ['message' => 'tools: unknown tool type']], 400);
            if (str_starts_with($user, 'SALES DIRECTOR APPROVAL')) { $GLOBALS['approver_prompts'][] = $user; return Http::response(['content' => [['type' => 'text', 'text' => json_encode($GLOBALS['fake_approve'] ?? ['approve' => true, 'why' => 'answers the question, right package'])]], 'usage' => []]); }
            if (str_starts_with($user, 'DEAL STRATEGIST')) return Http::response(['content' => [['type' => 'text', 'text' => json_encode(['stage' => 'evaluating', 'real_concern' => 'value', 'next_commitment' => 'reply to one question', 'technique' => 'label + calibrated question', 'points' => ['x']])]], 'usage' => []]);
            if (str_starts_with($user, 'CLOSER REVIEW')) return Http::response(['content' => [['type' => 'text', 'text' => json_encode($GLOBALS['fake_review'] ?? ['score' => 9, 'why' => 'good', 'better_html' => ''])]], 'usage' => []]);
            if (str_starts_with($user, 'LESSON JUDGE')) { preg_match_all('/#(\d+) /', $user, $ids); return Http::response(['content' => [['type' => 'text', 'text' => json_encode(['decisions' => array_map(fn ($i) => ['id' => (int) $i, 'keep' => ! str_contains($user, "#$i [closing] Always mention") , 'why' => 'ok'], $ids[1])])]], 'usage' => []]); }
            if (str_starts_with($user, 'LESSON CLEANUP')) { preg_match_all('/#(\d+) /', $user, $ids); return Http::response(['content' => [['type' => 'text', 'text' => json_encode(['retire' => array_slice(array_map('intval', $ids[1]), 0, 3)])]], 'usage' => []]); }
            if (str_contains($user, 'Find at most 4 NEW') || str_contains($user, 'Study this')) {
                $j = $GLOBALS['fake_lessons'] ?? ['lessons' => []];
                return Http::response(['content' => [['type' => 'text', 'text' => json_encode($j)]], 'usage' => []]);
            }
            if (str_contains($user, 'FACTS (JSON)')) {
                $j = ['store_name' => 'Buffalo Jackson', 'strength' => 'Strong product photos', 'aov_used' => 120, 'findings' => [
                    ['title' => 'Shipping cost hidden until checkout', 'detail' => 'Cart page shows no shipping line', 'shopper_thinks' => 'What will this really cost?', 'priority' => 'critical', 'quick_win' => true],
                    ['title' => 'No reviews on product pages', 'detail' => 'Product page has no stars', 'shopper_thinks' => 'Is this legit?', 'priority' => 'medium', 'quick_win' => false]]];
            } else {
                $link = preg_match('/PAYMENT LINK \(use exactly\): (\S+)/', $user, $m) ? $m[1] : null;
                $html = '<p>Hi Chris,</p><p>Thanks for writing back. I looked at your store this morning and the first thing I noticed is that shipping only shows up at checkout, which makes people hesitate right at the end.</p>'
                    .($link ? '<p><a href="'.$link.'">Pay securely by card</a></p>' : '<p>Want me to send over the short list of fixes for that page?</p>');
                $j = ['html' => $html, 'technique' => 'label the cost', 'needs_owner' => ''];
            }
            return Http::response(['content' => [['type' => 'text', 'text' => json_encode($j)]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]]);
        }
        if (str_starts_with($url, 'https://sender.test/api/sync')) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            return Http::response(['events' => array_values(array_filter($GLOBALS['sender_events'], fn ($e) => $e['id'] > (int) ($q['since'] ?? 0)))]);
        }
        if (str_starts_with($url, 'https://api.razorpay.com/v1/payment_links')) {
            if ($req->method() === 'POST') return Http::response(['id' => 'plink_'.(count($GLOBALS['rzp_made'] ?? []) + 1), 'short_url' => 'https://rzp.io/i/abc'.(count($GLOBALS['rzp_made'] = array_merge($GLOBALS['rzp_made'] ?? [], [$req['amount']])))]);
            return Http::response(['id' => basename($url), 'status' => $GLOBALS['rzp_status']]);
        }
        if (str_contains($url, 'products.json')) return Http::response(['products' => [['title' => 'Bag', 'handle' => 'bag', 'variants' => [['price' => '120.00']]]]]);
        return Http::response('<html><head><meta property="og:price:currency" content="USD"><script>Shopify.currency = {"active":"USD"}</script></head><body>Store $120.00</body></html>', 200);
    });
}
