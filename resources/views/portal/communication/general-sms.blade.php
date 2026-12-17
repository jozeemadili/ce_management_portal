@extends('layouts.admin.master')

@section('title', 'General SMS')

@push('css')
@include('portal.programs.partials.styles')
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>General SMS</h3>
    @endslot
    <li class="breadcrumb-item">Communication</li>
    <li class="breadcrumb-item active">General SMS</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="row">
<div class="col-xl-7 mb-3">
<form method="POST" action="{{ route('general-sms.store') }}" class="card prog-card h-100" id="smsForm">
    @csrf
    <div class="card-body">
        <p class="modal-section-label">Who gets it</p>
        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label class="form-label">Church</label>
                <select name="church" class="form-select" id="smsChurch">
                    <option value="">All my churches</option>
                    @foreach($churches as $c)
                        <option value="{{ $c->id }}" @selected(old('church') == $c->id)>{{ strtoupper($c->name) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Group</label>
                <select name="group" class="form-select" id="smsGroup">
                    @foreach($groups as $k => $l)
                        <option value="{{ $k }}" @selected(old('group', 'all') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 d-none" id="smsCellBox">
                <label class="form-label">Cell</label>
                <select name="cell_id" class="form-select" id="smsCell">
                    <option value="">Choose a cell...</option>
                    @foreach($cells as $c)
                        <option value="{{ $c->id }}" data-church="{{ $c->church_id }}" @selected(old('cell_id') == $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 d-none" id="smsDeptBox">
                <label class="form-label">Department</label>
                <select name="department_id" class="form-select" id="smsDept">
                    <option value="">Choose a department...</option>
                    @foreach($departments as $d)
                        <option value="{{ $d->id }}" data-church="{{ $d->church_id }}" @selected(old('department_id') == $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="alert alert-light border py-2" id="smsCount">Counting recipients...</div>

        <p class="modal-section-label">Message</p>
        <textarea name="message" id="smsMessage" class="form-control" rows="5" maxlength="612" required placeholder="e.g. Beloved, join us this Sunday at 9am for a special service. God bless you!">{{ old('message') }}</textarea>
        <div class="d-flex justify-content-between text-muted mt-1" style="font-size:.8rem;">
            <span id="smsChars">0 characters</span>
            <span>Everyone gets the same message. Avoid emojis: they make each SMS shorter.</span>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-between align-items-center">
        <span class="text-muted" style="font-size:.85rem;">
            @if(!is_null($balance)) SMS balance: <strong>{{ number_format($balance) }}</strong> @endif
        </span>
        <button class="btn btn-primary" id="smsSend"><i class="icofont icofont-paper-plane"></i> Send SMS</button>
    </div>
</form>
</div>

<div class="col-xl-5 mb-3">
<div class="card prog-card h-100"><div class="card-body">
    <p class="modal-section-label">Sent recently</p>
    @forelse($history as $b)
        <div class="py-2" style="border-bottom:1px solid #f0f2f7;">
            <div class="d-flex justify-content-between">
                <strong style="font-size:.85rem;">{{ $b->audience['label'] ?? '' }}</strong>
                @php $cls = ['sent' => 'success', 'partial' => 'warning', 'failed' => 'danger', 'sending' => 'info'][$b->status] ?? 'secondary'; @endphp
                <span class="badge bg-{{ $cls }}">{{ $b->status === 'sending' ? 'Sending' : $b->sent . ' / ' . $b->recipients }}</span>
            </div>
            <div style="font-size:.85rem; white-space:pre-line;">{{ \Illuminate\Support\Str::limit($b->message, 160) }}</div>
            <div class="text-muted" style="font-size:.75rem;">
                {{ $b->created_at->format('d M Y H:i') }} &middot; {{ trim(optional($b->sender)->first_name . ' ' . optional($b->sender)->last_name) }}
                @if($b->status === 'failed' || $b->status === 'partial') &middot; <span class="text-danger">{{ $b->result }}</span> @endif
            </div>
        </div>
    @empty
        <div class="text-muted" style="font-size:.85rem;">No general SMS sent yet.</div>
    @endforelse
</div></div>
</div>
</div>

</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('smsForm'), church = document.getElementById('smsChurch'), group = document.getElementById('smsGroup'),
        cell = document.getElementById('smsCell'), dept = document.getElementById('smsDept'), msg = document.getElementById('smsMessage'),
        countBox = document.getElementById('smsCount'), recipients = 0, timer;

    function parts() { var n = msg.value.length; return n === 0 ? 0 : (n <= 160 ? 1 : Math.ceil(n / 153)); }
    function showChars() {
        document.getElementById('smsChars').textContent = msg.value.length + ' characters - ' + parts() + ' SMS per person';
        showCount();
    }
    function showCount() {
        countBox.innerHTML = recipients
            ? 'Goes to <strong>' + recipients.toLocaleString() + '</strong> ' + (recipients === 1 ? 'person' : 'people') + (parts() ? ' &middot; about <strong>' + (recipients * parts()).toLocaleString() + '</strong> SMS credits' : '')
            : 'Nobody in this group has a valid phone number yet.';
    }
    function filterOptions(select) {
        Array.prototype.forEach.call(select.options, function (o) {
            if (!o.value) return;
            o.hidden = church.value && o.dataset.church !== church.value;
            if (o.hidden && o.selected) select.value = '';
        });
    }
    function refresh() {
        document.getElementById('smsCellBox').classList.toggle('d-none', group.value !== 'cell');
        document.getElementById('smsDeptBox').classList.toggle('d-none', group.value !== 'department');
        filterOptions(cell); filterOptions(dept);
        clearTimeout(timer);
        timer = setTimeout(function () {
            countBox.textContent = 'Counting recipients...';
            var q = new URLSearchParams(new FormData(form)); q.delete('_token'); q.delete('message');
            fetch(@json(route('general-sms.count')) + '?' + q.toString(), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); }).then(function (d) { recipients = d.count; showCount(); });
        }, 250);
    }
    [church, group, cell, dept].forEach(function (el) { el.addEventListener('change', refresh); });
    msg.addEventListener('input', showChars);
    form.addEventListener('submit', function (e) {
        if (!recipients) { e.preventDefault(); alert('Nobody in this group has a valid phone number.'); return; }
        if (!confirm('Send this SMS to ' + recipients + ' ' + (recipients === 1 ? 'person' : 'people') + ' (about ' + recipients * parts() + ' SMS credits)?\nThis cannot be undone.')) { e.preventDefault(); return; }
        document.getElementById('smsSend').disabled = true;
    });
    refresh(); showChars();
})();
</script>
@endpush
