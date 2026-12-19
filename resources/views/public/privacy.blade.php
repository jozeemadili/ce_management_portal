@extends('public.legal-layout')
@section('title', 'Privacy Policy')
@section('content')
<p class="muted">Last updated: {{ $updated }}</p>

<div class="sw">
<strong>Kwa ufupi (Kiswahili):</strong> Programu ya My Church inatumiwa na washirika wa Christ Embassy Tanzania. Tunahifadhi jina, namba ya simu,
tarehe ya kuzaliwa (ukiiweka), mahudhurio, ahadi na michango yako, na taarifa za roho mpya unazozirekodi. Hatuuzi taarifa zako wala hatuonyeshi matangazo.
Taarifa zinaonekana kwa viongozi wa kanisa lako tu kwa kazi za kanisa. Unaweza kuomba kufutwa kwa akaunti yako wakati wowote:
<a href="{{ route('public.delete-account') }}">{{ route('public.delete-account') }}</a>.
</div>

<h2>Who we are</h2>
<p>The My Church app ("the app") and the portal at <a href="{{ url('/') }}">{{ parse_url(url('/'), PHP_URL_HOST) }}</a> are run by
Christ Embassy Tanzania ("the church", "we") for its members, cell leaders, pastors and partners.</p>

<h2>What we collect</h2>
<ul>
  <li><strong>Account details:</strong> your name and phone number(s), used to log in and to recognise you at church. Optionally your date of birth (to celebrate your birthday).</li>
  <li><strong>Church records:</strong> the church, cell and department you belong to, service and program attendance (including QR check-ins), registrations and payments for programs, pledges and contributions, cell meeting reports, Bible class progress and prayer sessions.</li>
  <li><strong>Souls you record:</strong> when you record someone you led to Christ or invited, we keep the details you enter (name, phone, area) and, if you choose, a photo and the location where you met them.</li>
  <li><strong>Location:</strong> only when you record a soul or check in and you allow it. We do not track your location in the background.</li>
  <li><strong>Photos:</strong> only photos you take or choose in the app (for example a soul's photo or a cell report attachment).</li>
  <li><strong>Technical data:</strong> a login token on your phone and basic server logs (time and IP address of requests) for security.</li>
</ul>

<h2>How we use it</h2>
<ul>
  <li>To run church activities: attendance, follow-up of new souls, cells, departments, programs, partnership and prayer.</li>
  <li>To send you SMS messages from the church (reminders, follow-up, birthday wishes). SMS are sent through our SMS provider.</li>
  <li>To produce reports for church leaders.</li>
</ul>
<p>We do <strong>not</strong> sell your data, show advertising, or use it for anything outside the church.</p>

<h2>Who can see it</h2>
<ul>
  <li>You can see your own records in the app.</li>
  <li>Pastors and leaders you are under (your church, cell, department) can see the records needed for their work, limited to their churches.</li>
  <li>Our service providers that help us run the system: our hosting provider and our SMS provider (only your phone number and the message).</li>
  <li>Authorities, only if the law requires it.</li>
</ul>

<h2>Security</h2>
<p>All data is sent over encrypted connections (HTTPS). Access in the portal is limited by role and church. Passwords are stored hashed.</p>

<h2>How long we keep it</h2>
<p>We keep church records while you are part of the church, because they form the church's history (for example attendance and contributions).
When your account is deleted we remove your login and personal contact details; anonymous totals in reports may remain.</p>

<h2>Your choices and rights</h2>
<ul>
  <li>See and correct your details in the app (My Phones &amp; Birthday) or by asking your church office.</li>
  <li>Turn off location or camera permission in your phone settings at any time.</li>
  <li>Ask us to delete your account and data: <a href="{{ route('public.delete-account') }}">How to delete your account</a>.</li>
</ul>

<h2>Children</h2>
<p>The app is meant for adults and church workers. Records of children (for example in cell attendance counts) are kept as numbers only.</p>

<h2>Contact</h2>
<div class="card">
  @if($contact['email'])<div>Email: <a href="mailto:{{ $contact['email'] }}">{{ $contact['email'] }}</a></div>@endif
  @if($contact['phone'])<div>Phone / WhatsApp: {{ $contact['phone'] }}</div>@endif
  @if($contact['address'])<div>Address: {{ $contact['address'] }}</div>@endif
</div>

<h2>Changes</h2>
<p>If we change this policy we will update the date at the top of this page.</p>
@endsection
