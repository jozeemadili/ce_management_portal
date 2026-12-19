@extends('public.legal-layout')
@section('title', 'Delete your account')
@section('content')
<div class="sw">
<strong>Kiswahili:</strong> Kufuta akaunti yako ya My Church, tuma ombi kutoka kwenye namba ya simu uliyosajiliwa nayo kwa njia moja hapa chini,
ukiandika <em>"Naomba kufuta akaunti yangu ya My Church"</em> pamoja na jina lako. Tutathibitisha kuwa ni wewe na kufuta ndani ya siku 30.
</div>

<h2>How to ask for deletion</h2>
<ol>
  <li>From the phone number registered in the My Church app, send a message saying <em>"Please delete my My Church account"</em> with your full name.</li>
  <li>Send it to:
    <div class="card" style="margin-top:8px">
      @if($contact['phone'])<div>Phone / WhatsApp: {{ $contact['phone'] }}</div>@endif
      @if($contact['email'])<div>Email: <a href="mailto:{{ $contact['email'] }}?subject=Delete%20my%20My%20Church%20account">{{ $contact['email'] }}</a></div>@endif
    </div>
  </li>
  <li>We confirm it is you, then delete your account within 30 days and reply to tell you it is done.</li>
</ol>

<h2>What is deleted</h2>
<ul>
  <li>Your login and access to the app and portal.</li>
  <li>Your personal contact details: phone numbers, date of birth, and your login tokens.</li>
</ul>

<h2>What may be kept</h2>
<ul>
  <li>Church records needed for the church's history and accounts, such as contributions and attendance totals, without your contact details.</li>
  <li>Records kept longer only where the law requires it (for example financial records).</li>
</ul>
<p class="muted">See also our <a href="{{ route('public.privacy') }}">Privacy Policy</a>.</p>
@endsection
