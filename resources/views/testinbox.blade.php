@extends('layout')
@section('body')
<div class="card"><h2>Test inbox (nakli - kuch bahar nahi gaya)</h2>
@forelse($mails as $m)<div class="mail {{ $m->folder === 'sent' ? 'out' : '' }}"><span class="mute">{{ $m->folder === 'sent' ? 'BHEJA' : 'AAYA' }} · {{ $m->from }} → {{ $m->to }}{{ $m->bcc ? ' (bcc '.$m->bcc.')' : '' }} · {{ $m->created_at->diffForHumans() }}</span><br><b>{{ $m->subject }}</b>
<div class="preview" style="margin-top:6px">{!! strip_tags($m->html ?: nl2br(e($m->text)), '<div><p><br><b><strong><i><em><ul><ol><li><a><span>') !!}</div></div>
@empty<p class="mute">Khaali.</p>@endforelse</div>
@endsection
