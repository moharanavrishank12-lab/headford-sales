@extends('layout')
@section('title', $l->label())
@section('body')
<div class="card"><h2>{{ $l->label() }} <span class="tag">{{ $l->stage }}</span></h2>
<div class="grid"><div><span class="mute">Email</span><br>{{ $l->email }}</div><div><span class="mute">Website</span><br>{{ $l->website ?: '-' }}</div>
<div><span class="mute">Consultant</span><br>{{ config('sales.consultants.'.$l->owner.'.name') }}</div><div><span class="mute">Average daam</span><br>{{ $l->aov ? '$'.round($l->aov) : '-' }}</div>
<div><span class="mute">Package</span><br>{{ $l->package ? $l->package.' $'.number_format($l->quoted_amount) : '-' }}</div>
<div><span class="mute">Invoice</span><br>@if($l->paylink_url)<a href="{{ $l->paylink_url }}" rel="noreferrer">{{ $l->paylink_url }}</a> (${{ $l->paylink_amount }})@else - @endif</div>
@if($l->sender_lead_no)<div><span class="mute">Cold lead</span><br>#{{ $l->sender_lead_no }}</div>@endif</div>
<form method="post" action="/lead/{{ $l->id }}" class="row" style="margin-top:12px">@csrf
<label style="flex:1;min-width:140px">Stage<select name="stage">@foreach($stages as $s)<option @selected($s === $l->stage)>{{ $s }}</option>@endforeach</select></label>
<label style="flex:1;min-width:140px">Package<select name="package"><option value="">(waisa hi)</option>@foreach(['Starter Fix|1250','Growth Fix|3500','Store Rebuild|7500','Custom Build|12000'] as $p)<option value="{{ $p }}">{{ str_replace('|',' $',$p) }}</option>@endforeach</select></label>
<label style="flex:1;min-width:110px">Custom daam $<input name="price" placeholder="14000"></label>
<label style="flex:1;min-width:150px">Approval<select name="approve"><option value="">(waisa hi)</option><option value="1">Har email mere OK se</option><option value="0">Apne aap bhejo</option></select></label>
<button>Save</button></form>
@if($l->stage === 'Won' && ! $l->final_link_id)<form method="post" action="/lead/{{ $l->id }}/final-invoice" style="margin-top:10px">@csrf<button>Store ready: final 50% invoice</button></form>@endif
@if($l->final_link_id)<p class="mute">Final invoice: {{ $l->final_link_url }} (${{ $l->final_amount }}) {!! $l->final_paid_at ? '<b class="ok">PAID</b>' : 'unpaid' !!}</p>@endif
</div>
@foreach($drafts as $d)<div class="card" id="d{{ $d->id }}"><h2>Draft {{ $d->kind }} · <span class="{{ $d->status === 'held' ? 'bad' : 'warn' }}">{{ $d->status === 'held' ? 'QA ne roka' : ($d->status === 'approved' ? 'approved, jayega '.optional($d->send_after)->diffForHumans() : 'aapke OK ka intezaar') }}</span></h2>
@if($d->qa_notes)<p class="bad">{!! nl2br(e($d->qa_notes)) !!}</p>@endif<p class="mute">Subject: {{ $d->subject }} · Technique: {{ $d->technique ?: '-' }}</p>
<div class="preview">{!! strip_tags($d->html, '<div><p><br><b><strong><i><em><ul><ol><li><a><span>') !!}</div>
<div class="row" style="margin-top:10px"><form class="inline" method="post" action="/draft/{{ $d->id }}/approve">@csrf<button>Approve</button></form>
<form class="inline" method="post" action="/draft/{{ $d->id }}/rewrite">@csrf<button class="sec">Dobara likho</button></form>
<form class="inline" method="post" action="/draft/{{ $d->id }}/reject">@csrf<button class="bad">Mat bhejo</button></form></div>
<details style="margin-top:10px"><summary>Khud edit karo</summary><form method="post" action="/draft/{{ $d->id }}/edit">@csrf<input name="subject" value="{{ $d->subject }}"><textarea name="html" rows="14">{{ $d->html }}</textarea><button style="margin-top:6px">Save + approve</button></form></details></div>@endforeach
@if($audit)<div class="card"><h2>Audit</h2><p><b>Strength:</b> {{ $audit['strength'] ?? '-' }}</p><ol>@foreach($audit['findings'] ?? [] as $f)<li><b>{{ $f['title'] ?? '' }}</b> <span class="tag">{{ $f['priority'] ?? '' }}</span><br>{{ $f['detail'] ?? '' }}</li>@endforeach</ol></div>@endif
<div class="card"><h2>Baatcheet</h2>@forelse($msgs as $m)<div class="mail {{ $m->direction }}"><span class="mute">{{ $m->direction === 'in' ? 'Lead' : ($m->kind === 'cold' ? 'Cold email' : ($m->kind === 'manual' ? 'Haath se' : 'Hum')) }} · {{ $m->at->format('Y-m-d H:i') }} UTC · {{ $m->subject }}</span><div style="white-space:pre-wrap">{{ \Illuminate\Support\Str::limit($m->text, 4000) }}</div></div>@empty<p class="mute">Kuch nahi.</p>@endforelse</div>
<div class="card"><h2>Timeline</h2><table>@foreach($timeline as $t)<tr><td class="mute" style="white-space:nowrap">{{ \Carbon\Carbon::parse($t->at)->diffForHumans() }}</td><td>{{ $t->text }}</td></tr>@endforeach</table></div>
@endsection
