<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Sales login</title>
<style>body{font:15px system-ui,sans-serif;background:#F5F6F8;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}form{background:#fff;padding:24px;border-radius:12px;border:1px solid #E3E7EC;width:min(340px,92vw)}input,button{width:100%;padding:10px;margin-top:10px;font:inherit;border-radius:6px;border:1px solid #ccc}button{background:#142D43;color:#fff;border:0}.m{color:#B3261E;font-size:13px}</style></head>
<body><form method="post" action="/login">@csrf<b>HeadFord Sales Manager</b>
@if(session('msg'))<p class="m">{{ session('msg') }}</p>@endif
@if($step === 'code')<input name="code" inputmode="numeric" placeholder="Gmail par aaya 6-digit code" autofocus>
@else<input type="password" name="password" placeholder="Password" autofocus>@endif
<button>Login</button></form></body></html>
