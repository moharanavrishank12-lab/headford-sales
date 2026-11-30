@extends('layout')
@section('title', 'Dimaag')
@section('body')
<div class="card"><h2>Sales ka dimaag - roz seekhta hai</h2>
<p class="mute">Roz raat 11 baje: (1) har bheje email ka nateeja dekh kar naye cases + technique scorecard (apne aap), (2) apne nateejon aur internet par sales ke tareeke padh kar naye <b>sabak</b> sujhata hai. Sabak aapke OK ke baad hi emails mein jaate hain.</p>
<div class="grid"><div><span class="mute">Asli cases (live)</span><br><b>{{ $cases }}</b> + 768 purane</div>
<div><span class="mute">Nateeje</span><br>@forelse($outcomes as $o => $n)<span class="tag">{{ $o }}: {{ $n }}</span> @empty - @endforelse</div>
<div><span class="mute">Chalu sabak</span><br><b>{{ $active->count() }}</b></div>
<div><span class="mute">Aakhri seekhna</span><br>{{ $last['at'] ?? 'abhi nahi' }}</div></div></div>

<div class="card"><h2>Aapke OK ke liye ({{ $proposed->count() }})</h2>
@forelse($proposed as $l)<div style="border-bottom:1px solid var(--line);padding:8px 0"><span class="tag">{{ $topics[$l->topic] ?? $l->topic }}</span> <span class="mute">{{ $l->source === 'study' ? 'padh kar' : 'apne nateejon se' }}</span>
<p style="margin:6px 0">{{ $l->text }}</p>@if($l->evidence)<p class="mute" style="margin:0 0 6px;font-size:12px">Saboot: {{ \Illuminate\Support\Str::limit($l->evidence, 300) }}</p>@endif
<form class="inline" method="post" action="/lesson/{{ $l->id }}/approve">@csrf<button>OK - chalu karo</button></form> <form class="inline" method="post" action="/lesson/{{ $l->id }}/reject">@csrf<button class="sec">Nahi</button></form></div>
@empty<p class="mute">Kuch nahi.</p>@endforelse</div>

<div class="card"><h2>Kya kaam kar raha hai (asli data)</h2>
@if($stats->isEmpty())<p class="mute">Live mode mein emails jaane ke 5 din baad yahan dikhega.</p>@else
<table><tr><th>Technique</th><th>Kitni baar</th><th>Jawab aaya</th><th>Haan bola</th></tr>@foreach($stats as $s)<tr><td>{{ $s['name'] }}</td><td>{{ $s['used'] }}</td><td>{{ round($s['replied'] / max(1, $s['used']) * 100) }}%</td><td>{{ round($s['yes'] / max(1, $s['used']) * 100) }}%</td></tr>@endforeach</table>@endif</div>

<div class="card"><h2>Chalu sabak ({{ $active->count() }})</h2>
@forelse($active->groupBy('topic') as $t => $g)<p style="margin:10px 0 4px"><b>{{ $topics[$t] ?? $t }}</b></p>
@foreach($g as $l)<div class="row" style="border-bottom:1px solid var(--line);padding:4px 0"><div style="flex:1">{{ $l->text }} <span class="mute">({{ ['own_data' => 'nateeje', 'study' => 'padhai', 'owner' => 'aap'][$l->source] ?? $l->source }})</span></div><form class="inline" method="post" action="/lesson/{{ $l->id }}/retire">@csrf<button class="sec">Band</button></form></div>@endforeach
@empty<p class="mute">Abhi koi nahi.</p>@endforelse</div>

<div class="card"><h2>Apna sabak sikhao</h2><form method="post" action="/brain/add" class="grid">@csrf
<label>Topic<select name="topic">@foreach($topics as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
<label style="grid-column:1/-1">Sabak (English mein, jaise: "When a lead says they already have a developer, ask what the developer is working on this month, then offer to handle only the conversion fixes.")<textarea name="text" rows="3"></textarea></label><div><button>Sikhao</button></div></form></div>
@endsection
