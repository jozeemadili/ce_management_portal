@extends('layouts.admin.master')

@section('title', 'Birthdays')

@push('css')
@include('portal.programs.partials.styles')
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Birthdays</h3>
    @endslot
    <li class="breadcrumb-item">Communication</li>
    <li class="breadcrumb-item active">Birthdays</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<form method="GET" class="prog-filter-bar row g-2 align-items-end">
    <div class="col-md-4">
        <label class="form-label">Church</label>
        <select name="church" class="form-select" onchange="this.form.submit()">
            <option value="">All my churches</option>
            @foreach($churches as $c)
                <option value="{{ $c->id }}" @selected($selected && $selected->id === $c->id)>{{ strtoupper($c->name) }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label">When</label>
        <select name="range" class="form-select" onchange="document.getElementById('bdMonth').classList.toggle('d-none', this.value !== 'pick'); if (this.value !== 'pick') this.form.submit()">
            @foreach($ranges as $k => $l)
                <option value="{{ $k }}" @selected($range === $k)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3 {{ $range === 'pick' ? '' : 'd-none' }}" id="bdMonth">
        <label class="form-label">Month</label>
        <select name="month" class="form-select" onchange="this.form.submit()">
            @foreach(range(1, 12) as $m)
                <option value="{{ $m }}" @selected($month === $m)>{{ \Carbon\Carbon::create(null, $m, 1)->format('F') }}</option>
            @endforeach
        </select>
    </div>
</form>

@if($missing)
<div class="alert alert-light border small">
    <strong>{{ number_format($missing) }}</strong> of {{ number_format($total) }} people have no date of birth yet. Add it in
    @menuVisible('church_setup.members')<a href="{{ route('member.management') }}">Membership</a> (edit a member) or @endmenuVisible
    ask them to add it under <em>Your Profile &gt; My birthday</em> (portal) or in the app.
</div>
@endif

<div class="row">
<div class="col-xl-8 mb-3">
<form method="POST" action="{{ route('birthdays.send') }}" class="card prog-card h-100" id="bdForm">
    @csrf
    <div class="card-body">
        <p class="modal-section-label">
            {{ $from->isSameDay($to) ? $from->format('l d M') : $from->format('d M') . ' - ' . $to->format('d M Y') }}
            &middot; {{ $rows->count() }} {{ $rows->count() === 1 ? 'birthday' : 'birthdays' }}
        </p>
        @if($rows->count())
        <div class="table-responsive">
            <table class="table prog-table align-middle">
                <thead><tr>
                    <th style="width:32px;"><input type="checkbox" class="form-check-input" id="bdAll" checked></th>
                    <th>Name</th><th>Birthday</th><th>Turns</th><th>Phone</th><th>Church</th>
                </tr></thead>
                <tbody>
                @foreach($rows as $r)
                    @php $m = $r['member']; $texted = in_array($m->id, $textedToday, true); @endphp
                    <tr>
                        <td><input type="checkbox" class="form-check-input bd-pick" name="member_ids[]" value="{{ $m->id }}" @checked(!$texted && $m->phone) @disabled(!$m->phone)></td>
                        <td>
                            <strong>{{ trim($m->first_name . ' ' . $m->last_name) }}</strong>
                            @if($m->member_type === 'new_soul')<span class="badge bg-light text-dark">new soul</span>@endif
                            @if($texted)<span class="badge bg-success">texted today</span>@endif
                        </td>
                        <td class="text-nowrap">{{ $r['date']->isToday() ? 'Today' : $r['date']->format('D d M') }}</td>
                        <td>{{ $r['age'] ?? '-' }}</td>
                        <td class="text-nowrap">{{ $m->phone ?: 'no phone' }}</td>
                        <td class="small">{{ optional($m->church)->name }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <p class="modal-section-label mt-3">Birthday message</p>
        <div class="mb-2">
            @foreach($placeholders as $tag => $label)
                <button type="button" class="btn btn-sm btn-outline-secondary me-1 bd-insert" data-tag="{{ $tag }}">+ {{ $label }}</button>
            @endforeach
        </div>
        <textarea name="message" id="bdMessage" class="form-control" rows="3" maxlength="612" required>{{ old('message', $settings['message']) }}</textarea>
        <div class="text-muted small mt-1" id="bdChars"></div>
        @else
            <div class="prog-empty text-muted">No birthdays {{ $range === 'today' ? 'today' : 'in this period' }}.</div>
        @endif
    </div>
    @if($rows->count())
    <div class="card-footer text-end">
        <button class="btn btn-primary" id="bdSend"><i class="icofont icofont-birthday-cake"></i> Send birthday SMS to <span id="bdCount">0</span></button>
    </div>
    @endif
</form>
</div>

<div class="col-xl-4 mb-3">
<div class="card prog-card h-100"><div class="card-body">
    <p class="modal-section-label">Automatic birthday SMS</p>
    <p class="small mb-2">
        Status: <strong class="{{ $settings['auto'] ? 'text-success' : 'text-muted' }}">{{ $settings['auto'] ? 'ON, every day at ' . $settings['time'] : 'OFF' }}</strong><br>
        <span class="text-muted">When on, everyone in every church with a birthday that day gets the message below automatically (once a day). Results appear under General SMS.</span>
    </p>
    @if($canSetAuto)
    <form method="POST" action="{{ route('birthdays.settings') }}">
        @csrf
        <div class="form-check form-switch mb-2">
            <input type="hidden" name="auto" value="0">
            <input class="form-check-input" type="checkbox" name="auto" value="1" id="bdAuto" @checked($settings['auto'])>
            <label class="form-check-label" for="bdAuto">Send automatically</label>
        </div>
        <label class="form-label">Time</label>
        <input type="time" name="time" class="form-control mb-2" value="{{ $settings['time'] }}" required>
        <label class="form-label">Message</label>
        <textarea name="message" class="form-control mb-2" rows="4" maxlength="612" required>{{ $settings['message'] }}</textarea>
        <button class="btn btn-outline-primary btn-sm">Save</button>
    </form>
    @else
        <div class="text-muted small">Only the super admin can switch this on or off.</div>
    @endif
</div></div>
</div>
</div>

</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('bdForm'); if (!form) return;
    var msg = document.getElementById('bdMessage'), all = document.getElementById('bdAll');
    function picks() { return form.querySelectorAll('.bd-pick:checked').length; }
    function update() {
        var c = document.getElementById('bdCount'); if (c) c.textContent = picks();
        if (msg) { var n = msg.value.length; document.getElementById('bdChars').textContent = n + ' characters - about ' + (n <= 160 ? 1 : Math.ceil(n / 153)) + ' SMS per person'; }
    }
    if (all) all.addEventListener('change', function () { form.querySelectorAll('.bd-pick:not(:disabled)').forEach(function (b) { b.checked = all.checked; }); update(); });
    form.querySelectorAll('.bd-pick').forEach(function (b) { b.addEventListener('change', update); });
    if (msg) msg.addEventListener('input', update);
    document.querySelectorAll('.bd-insert').forEach(function (b) {
        b.addEventListener('click', function () {
            var s = msg.selectionStart || msg.value.length;
            msg.value = msg.value.slice(0, s) + b.dataset.tag + msg.value.slice(msg.selectionEnd || s); msg.focus(); update();
        });
    });
    form.addEventListener('submit', function (e) {
        if (!picks()) { e.preventDefault(); alert('Tick at least one person.'); return; }
        if (!confirm('Send the birthday SMS to ' + picks() + ' ' + (picks() === 1 ? 'person' : 'people') + '?')) { e.preventDefault(); return; }
        document.getElementById('bdSend').disabled = true;
    });
    update();
})();
</script>
@endpush
