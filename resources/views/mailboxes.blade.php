@extends('layout')
@section('body')
<div class="card"><h2>Mailboxes</h2><p class="mute">Har mailbox ek baar "Connect" karke usi account se Google par "Allow" karo. Sirf yeh 3 mailbox jud sakte hain.</p>
<table>@foreach($boxes as $b)<tr><td><b>{{ $b['email'] }}</b><br><span class="mute">{{ $b['row'] && $b['row']->connected_at ? 'Juda: '.$b['row']->connected_at->diffForHumans() : 'Juda nahi' }}</span>@if($b['row'] && $b['row']->last_error)<br><span class="bad">{{ $b['row']->last_error }}</span>@endif</td>
<td><a href="/oauth/google/start?mailbox={{ urlencode($b['email']) }}"><button>{{ $b['row'] && $b['row']->refresh_token ? 'Dobara connect' : 'Connect' }}</button></a></td></tr>@endforeach</table></div>
@endsection
