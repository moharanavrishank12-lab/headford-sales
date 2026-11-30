<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="refresh" content="300"><meta name="robots" content="noindex,nofollow"><title>@yield('title', 'HeadFord Sales Manager')</title>
<style>
:root{--bg:#F5F6F8;--card:#fff;--ink:#1B2430;--mute:#5F6B7A;--line:#E3E7EC;--brand:#142D43;--ok:#1D7A4D;--warn:#9A5B00;--bad:#B3261E;--chip:#EEF2F6}
@media (prefers-color-scheme: dark){:root{--bg:#0F1419;--card:#172028;--ink:#E6EBF0;--mute:#93A1B0;--line:#26323D;--brand:#8FB8DE;--ok:#5CC28F;--warn:#E3A84B;--bad:#F07A70;--chip:#1F2B36}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.5 system-ui,"Segoe UI",sans-serif}
header{background:#142D43;color:#fff;padding:12px 16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
header a{color:#fff;text-decoration:none}main{max-width:1200px;margin:0 auto;padding:16px}
.grid{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr))}
.card{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:14px 16px;margin-bottom:12px;overflow-wrap:anywhere}
h2{font-size:15px;margin:0 0 10px}.pipe{display:flex;gap:6px;flex-wrap:wrap}.st{flex:1;min-width:90px;background:var(--chip);border-radius:8px;padding:8px 10px}
.st .n{font-size:22px;font-weight:600}.st .l{font-size:12px;color:var(--mute)}
table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:7px 8px;border-bottom:1px solid var(--line);vertical-align:top}th{font-size:12px;color:var(--mute)}
.tag{display:inline-block;padding:1px 8px;border-radius:99px;background:var(--chip);font-size:12px}.ok{color:var(--ok)}.warn{color:var(--warn)}.bad{color:var(--bad)}.mute{color:var(--mute)}
a{color:var(--brand)}button{background:#142D43;color:#fff;border:0;border-radius:6px;padding:7px 12px;cursor:pointer;font:inherit}
button.sec{background:var(--chip);color:var(--ink)}button.bad{background:var(--bad);color:#fff}
form.inline{display:inline}textarea,input,select{width:100%;font:inherit;padding:7px;border:1px solid var(--line);border-radius:6px;background:var(--card);color:var(--ink)}
.mail{border:1px solid var(--line);border-left:4px solid var(--warn);border-radius:8px;padding:10px;margin:8px 0}.mail.out{border-left-color:var(--ok)}
.preview{background:#fff;color:#222;border-radius:8px;padding:12px;border:1px solid var(--line)}.row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.flash{background:#FFF7E0;color:#5A4300;border-radius:8px;padding:8px 12px;margin-bottom:12px}
@media (max-width:700px){.hide-m{display:none}}
</style></head><body>
<header><a href="/"><b>HeadFord Sales Manager</b></a>
<span class="row"><span class="tag" style="background:{{ config('sales.mode') === 'live' ? '#1D7A4D' : '#9A5B00' }};color:#fff">{{ config('sales.mode') === 'live' ? 'LIVE' : 'TEST MODE - nakli mailbox' }}</span>
<a href="/brain">Dimaag</a><a href="/mailboxes">Mailboxes</a>@if(config('sales.mode') === 'test')<a href="/test-inbox">Test inbox</a>@endif
<form class="inline" method="post" action="/check">@csrf<button class="sec">Check now</button></form><a href="/logout">Logout</a></span></header>
<main>@if(session('msg'))<div class="flash">{{ session('msg') }}</div>@endif @yield('body')</main></body></html>
