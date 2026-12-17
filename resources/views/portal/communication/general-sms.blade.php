@extends('layouts.admin.master')

@section('title', 'General SMS')

@push('css')
@include('portal.programs.partials.styles')
<link rel="stylesheet" type="text/css" href="{{ asset('assets/css/select2.css') }}">
<style>
    .sms-target .btn { min-width: 120px; }
    .sms-history a.sms-row { display: block; color: inherit; padding: 10px 4px; border-bottom: 1px solid #f0f2f7; text-decoration: none; }
    .sms-history a.sms-row:hover { background: #f8fafc; }
    #previewTable td { font-size: .82rem; vertical-align: top; }
    .select2-container { width: 100% !important; }
</style>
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
    <input type="hidden" name="member_ids" id="smsMemberIds">
    <div class="card-body">
        <p class="modal-section-label">Who gets it</p>
        <div class="btn-group sms-target mb-3 flex-wrap" role="group">
            @foreach($targets as $k => $l)
                <input type="radio" class="btn-check" name="target" id="target_{{ $k }}" value="{{ $k }}" @checked(old('target', 'churches') === $k)>
                <label class="btn btn-outline-primary" for="target_{{ $k }}">{{ $l }}</label>
            @endforeach
        </div>

        <div class="mb-3" data-target="churches">
            <label class="form-label">Churches <small class="text-muted">(leave empty for all my churches)</small></label>
            <select name="church_ids[]" class="form-select sms-multi" multiple data-placeholder="All my churches">
                @foreach($churches as $c)
                    <option value="{{ $c->id }}">{{ strtoupper($c->name) }}{{ optional($c->church_designation)->name ? ' (' . $c->church_designation->name . ')' : '' }}</option>
                @endforeach
            </select>
            <div class="form-check mt-2">
                <input type="hidden" name="include_sub" value="0">
                <input class="form-check-input" type="checkbox" name="include_sub" value="1" id="includeSub" checked>
                <label class="form-check-label" for="includeSub">Include every church under the chosen ones (a whole zone or group)</label>
            </div>
        </div>
        <div class="mb-3 d-none" data-target="cells">
            <label class="form-label">Cells</label>
            <select name="cell_ids[]" class="form-select sms-multi" multiple data-placeholder="Choose one or more cells">
                @foreach($cells as $c)
                    <option value="{{ $c->id }}">{{ strtoupper($c->name) }} - {{ optional($c->church)->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-3 d-none" data-target="departments">
            <label class="form-label">Departments</label>
            <select name="department_ids[]" class="form-select sms-multi" multiple data-placeholder="Choose one or more departments">
                @foreach($departments as $d)
                    <option value="{{ $d->id }}">{{ $d->name }} - {{ optional($d->church)->name }}</option>
                @endforeach
            </select>
        </div>

        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label class="form-label">People</label>
                <select name="people" class="form-select">
                    @foreach($peopleOptions as $k => $l)
                        <option value="{{ $k }}" @selected(old('people', 'all') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">
                    <input type="checkbox" class="form-check-input me-1" id="randomOn"> Only some, picked at random
                </label>
                <input type="number" name="random" id="randomN" class="form-control" min="1" placeholder="How many? e.g. 20" disabled>
            </div>
        </div>

        <p class="modal-section-label">Message</p>
        <div class="mb-2">
            <span class="text-muted me-1" style="font-size:.8rem;">Put the person's name in the message:</span>
            @foreach($placeholders as $tag => $label)
                <button type="button" class="btn btn-sm btn-outline-secondary me-1 sms-insert" data-tag="{{ $tag }}">+ {{ $label }}</button>
            @endforeach
        </div>
        <textarea name="message" id="smsMessage" class="form-control" rows="5" maxlength="612" required placeholder="e.g. Dear {first_name}, join us this Sunday at 9am for a special service. God bless you!">{{ old('message') }}</textarea>
        <div class="d-flex justify-content-between text-muted mt-1" style="font-size:.8rem;">
            <span id="smsChars">0 characters</span>
            <span>Avoid emojis: they make each SMS shorter.</span>
        </div>
    </div>
    <div class="card-footer d-flex justify-content-between align-items-center">
        <span class="text-muted" style="font-size:.85rem;">
            @if(!is_null($balance)) SMS balance: <strong>{{ number_format($balance) }}</strong> @endif
        </span>
        <button type="button" class="btn btn-primary" id="smsPreview"><i class="icofont icofont-eye-alt"></i> Preview recipients &amp; message</button>
    </div>
</form>
</div>

<div class="col-xl-5 mb-3">
<div class="card prog-card h-100"><div class="card-body sms-history">
    <p class="modal-section-label">Sent recently <small class="text-muted text-lowercase">(click one to see every recipient)</small></p>
    @forelse($history as $b)
        <a class="sms-row" href="{{ route('general-sms.show', $b) }}">
            <div class="d-flex justify-content-between gap-2">
                <strong style="font-size:.85rem;">{{ $b->audience['label'] ?? '' }}</strong>
                <span class="text-nowrap">
                    @if($b->status === 'sending')
                        <span class="badge bg-info">Sending</span>
                    @else
                        <span class="badge bg-success" title="Delivered">{{ $b->delivered }} delivered</span>
                        <span class="badge bg-light text-dark" title="Sent">{{ $b->sent }}/{{ $b->recipients }}</span>
                        @if($b->failed)<span class="badge bg-danger">{{ $b->failed }} failed</span>@endif
                    @endif
                </span>
            </div>
            <div style="font-size:.85rem; white-space:pre-line;">{{ \Illuminate\Support\Str::limit($b->message, 140) }}</div>
            <div class="text-muted" style="font-size:.75rem;">{{ $b->created_at->format('d M Y H:i') }} &middot; {{ trim(optional($b->sender)->first_name . ' ' . optional($b->sender)->last_name) }}</div>
        </a>
    @empty
        <div class="text-muted" style="font-size:.85rem;">No general SMS sent yet.</div>
    @endforelse
</div></div>
</div>
</div>

</div>

{{-- Preview: who gets it and what each person reads --}}
<div class="modal fade" id="previewModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="icofont icofont-eye-alt"></i> Check before sending</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="previewSummary" class="alert alert-light border"></div>
                <div class="table-responsive">
                    <table class="table table-sm prog-table" id="previewTable">
                        <thead><tr><th>#</th><th>Name</th><th>Phone</th><th>Message they get</th><th class="text-end">SMS</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div id="previewMore" class="text-muted small"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary d-none" id="pickAgain"><i class="icofont icofont-refresh"></i> Pick others at random</button>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Back to edit</button>
                <button type="button" class="btn btn-primary" id="smsSend"><i class="icofont icofont-paper-plane"></i> Send now</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/select2/select2.full.min.js') }}"></script>
<script>
(function () {
    var form = document.getElementById('smsForm'), msg = document.getElementById('smsMessage'),
        ids = document.getElementById('smsMemberIds'), randomOn = document.getElementById('randomOn'), randomN = document.getElementById('randomN'),
        modalEl = document.getElementById('previewModal'), modal = window.bootstrap ? new bootstrap.Modal(modalEl) : null, last = null;

    if (window.jQuery && jQuery.fn.select2) {
        jQuery('.sms-multi').each(function () {
            jQuery(this).select2({ width: '100%', placeholder: this.dataset.placeholder, allowClear: true, closeOnSelect: false });
        }).on('change', function () { ids.value = ''; });
    }

    function target() { return form.querySelector('[name=target]:checked').value; }
    function showTarget() {
        form.querySelectorAll('[data-target]').forEach(function (el) { el.classList.toggle('d-none', el.dataset.target !== target()); });
        ids.value = '';
    }
    function parts(text) { var n = text.length; return n === 0 ? 0 : (n <= 160 ? 1 : Math.ceil(n / 153)); }
    function showChars() {
        document.getElementById('smsChars').textContent = msg.value.length + ' characters - about ' + parts(msg.value) + ' SMS per person'
            + (/\{(first|full)_name\}/.test(msg.value) ? ' (names make it a little longer)' : '');
    }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }

    form.querySelectorAll('[name=target]').forEach(function (r) { r.addEventListener('change', showTarget); });
    form.querySelectorAll('select[name=people], #includeSub, #randomN').forEach(function (el) { el.addEventListener('change', function () { ids.value = ''; }); });
    randomOn.addEventListener('change', function () { randomN.disabled = !randomOn.checked; if (randomOn.checked) randomN.focus(); else randomN.value = ''; ids.value = ''; });
    msg.addEventListener('input', showChars);
    document.querySelectorAll('.sms-insert').forEach(function (b) {
        b.addEventListener('click', function () {
            var s = msg.selectionStart || msg.value.length, e = msg.selectionEnd || s;
            msg.value = msg.value.slice(0, s) + b.dataset.tag + msg.value.slice(e);
            msg.focus(); msg.selectionStart = msg.selectionEnd = s + b.dataset.tag.length; showChars();
        });
    });

    function preview(fresh) {
        if (!msg.value.trim()) { alert('Write the message first.'); msg.focus(); return; }
        if (randomOn.checked && !(parseInt(randomN.value, 10) > 0)) { alert('How many people should be picked at random?'); randomN.focus(); return; }
        if (fresh) ids.value = '';
        var btn = document.getElementById('smsPreview'); btn.disabled = true;
        fetch(@json(route('general-sms.preview')), { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                btn.disabled = false; last = d;
                var sum = document.getElementById('previewSummary'), body = document.querySelector('#previewTable tbody');
                if (d.error || !d.count) {
                    sum.innerHTML = '<span class="text-danger">' + esc(d.error || 'Nobody in this group has a valid phone number.') + '</span>';
                    body.innerHTML = ''; document.getElementById('smsSend').disabled = true;
                } else {
                    sum.innerHTML = '<strong>' + esc(d.label) + '</strong><br>Goes to <strong>' + d.count.toLocaleString() + '</strong> ' + (d.count === 1 ? 'person' : 'people')
                        + ' &middot; about <strong>' + d.credits.toLocaleString() + '</strong> SMS credits.';
                    body.innerHTML = d.rows.map(function (r, i) {
                        return '<tr><td>' + (i + 1) + '</td><td>' + esc(r.name) + '</td><td class="text-nowrap">' + esc(r.phone) + '</td><td style="white-space:pre-line">' + esc(r.message) + '</td><td class="text-end">' + parts(r.message) + '</td></tr>';
                    }).join('');
                    document.getElementById('smsSend').disabled = false;
                }
                document.getElementById('previewMore').textContent = d.more ? '...and ' + d.more.toLocaleString() + ' more (not listed here).' : '';
                ids.value = d.member_ids ? d.member_ids.join(',') : '';
                document.getElementById('pickAgain').classList.toggle('d-none', !d.member_ids);
                modal && modal.show();
            })
            .catch(function () { btn.disabled = false; alert('Could not load the preview. Check your connection and try again.'); });
    }
    document.getElementById('smsPreview').addEventListener('click', function () { preview(true); });
    document.getElementById('pickAgain').addEventListener('click', function () { preview(true); });
    document.getElementById('smsSend').addEventListener('click', function () {
        if (!last || !last.count) return;
        if (!confirm('Send to ' + last.count + ' ' + (last.count === 1 ? 'person' : 'people') + ' (about ' + last.credits + ' SMS credits)? This cannot be undone.')) return;
        this.disabled = true; form.submit();
    });
    showTarget(); showChars();
})();
</script>
@endpush
