@extends('layout')
@section('body')
<div class="card"><div class="grid">@foreach($health as [$k,$v,$c])<div><span class="mute">{{ $k }}</span><br><b class="{{ $c }}">{{ $v }}</b></div>@endforeach</div></div>
<div class="card"><h2>Lead life cycle</h2><div class="pipe">@foreach($stages as $s)<div class="st"><div class="n">{{ $counts[$s] ?? 0 }}</div><div class="l">{{ $s }}</div></div>@endforeach</div>
<p class="mute" style="margin:10px 0 0">Won: <b>{{ $won->n }}</b> deals, ${{ number_format($won->v) }} · Open proposals: ${{ number_format($open) }}</p></div>
<div class="grid">
<div class="card"><h2>Aapki zarurat ({{ $alerts->count() }})</h2>
@forelse($alerts as $a)<div class="row" style="border-bottom:1px solid var(--line);padding:6px 0"><span class="{{ $a->level === 'high' ? 'bad' : 'warn' }}">●</span><div style="flex:1">{{ $a->text }} @if($a->lead_id)<a href="/lead/{{ $a->lead_id }}">kholo</a>@endif<br><span class="mute">{{ $a->created_at->diffForHumans() }}</span></div><form class="inline" method="post" action="/alert/{{ $a->id }}/done">@csrf<button class="sec">Done</button></form></div>
@empty<p class="mute">Sab theek.</p>@endforelse</div>
<div class="card"><h2>Approval ke liye ({{ $drafts->count() }})</h2>
@forelse($drafts as $d)<div style="border-bottom:1px solid var(--line);padding:6px 0"><a href="/lead/{{ $d->lead_id }}#d{{ $d->id }}">{{ $d->lead->label() }}</a> <span class="mute">· {{ config('sales.consultants.'.$d->lead->owner.'.name') }} · {{ $d->kind }}</span><br>
@if($d->status === 'held')<span class="bad">QA ne roka:</span> <span class="mute">{{ \Illuminate\Support\Str::limit(strtok($d->qa_notes, "\n"), 120) }}</span>@else<span class="warn">aapke OK ka intezaar</span>@endif</div>
@empty<p class="mute">Kuch nahi.</p>@endforelse</div></div>
<div class="card"><h2>Saari leads</h2><div style="overflow-x:auto"><table><tr><th>Lead</th><th>Consultant</th><th>Stage</th><th class="hide-m">Package</th><th class="hide-m">Lead se</th><th class="hide-m">Hamse</th><th>Agla follow-up</th></tr>
@forelse($leads as $l)<tr><td><a href="/lead/{{ $l->id }}">{{ $l->label() }}</a><br><span class="mute">{{ $l->email }}</span></td><td>{{ config('sales.consultants.'.$l->owner.'.name') }}</td>
<td><span class="tag">{{ $l->stage }}</span>@if($l->needs_action)<br><span class="warn">{{ $l->needs_action }}</span>@endif</td>
<td class="hide-m">{{ $l->package ? $l->package.' $'.number_format($l->quoted_amount) : '-' }}</td><td class="hide-m">{{ optional($l->last_in_at)->diffForHumans() ?? '-' }}</td><td class="hide-m">{{ optional($l->last_out_at)->diffForHumans() ?? '-' }}</td>
<td>{{ $l->next_followup_at ? $l->next_followup_at->diffForHumans().' (#'.($l->followups_sent + 1).')' : '-' }}</td></tr>
@empty<tr><td colspan="7" class="mute">Abhi koi lead nahi.</td></tr>@endforelse</table></div></div>
@if(config('sales.mode') === 'test')
<div class="card"><h2>Rehearsal: nakli lead email</h2><p class="mute">Sirf test mode. Nakli inbox mein jata hai.</p>
<form method="post" action="/test-lead" class="grid">@csrf<label>To<select name="to"><option value="mark">Mark</option><option value="vijay">Vijay</option></select></label>
<label>Lead email<input name="from" value="owner@buffalojackson.com"></label><label>Naam<input name="name" value="Chris"></label><label>Subject<input name="subject" value="Re: quick question about your store"></label>
<label style="grid-column:1/-1">Message<textarea name="body" rows="3">What did you find on our site, and what would it cost to fix?</textarea></label><div><button>Bhejo</button></div></form></div>
@endif
@endsection
