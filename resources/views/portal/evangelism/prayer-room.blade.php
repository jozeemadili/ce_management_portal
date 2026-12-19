@extends('layouts.admin.master')

@section('title', 'Prayer Room')

@push('css')
@include('portal.programs.partials.styles')
<link rel="stylesheet" type="text/css" href="{{ asset('assets/css/select2.css') }}">
<style>
    .pr-card { border: 1px solid #e3e8f0; border-radius: 12px; padding: 14px; margin-bottom: 12px; }
    .pr-need { white-space: pre-line; background: #faf7ff; border-left: 3px solid #7c5cd1; padding: 8px 10px; border-radius: 6px; margin: 8px 0; }
    .pr-log { font-size: .8rem; color: #6b7280; border-top: 1px dashed #e3e8f0; padding-top: 6px; margin-top: 6px; }
    .select2-container { width: 100% !important; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Prayer Room</h3>
    @endslot
    @slot('breadcrumb_action_buttons')
        <li><a class="btn btn-primary" href="{{ route('prayer-time.index') }}"><i class="icofont icofont-ui-play"></i> Start Praying (timer)</a></li>
    @endslot
    <li class="breadcrumb-item">Evangelism</li>
    <li class="breadcrumb-item active">Prayer Room</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <ul class="nav nav-pills">
        @foreach(\App\Models\PrayerRequest::STATUSES as $k => $l)
            <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('prayer-room.index', array_filter(['status' => $k, 'church' => request('church')])) }}">{{ $l }} <span class="badge bg-light text-dark">{{ $counts[$k] ?? 0 }}</span></a></li>
        @endforeach
    </ul>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#prAdd"><i class="icofont icofont-plus"></i> Put someone in the Prayer Room</button>
</div>

<form method="GET" class="prog-filter-bar row g-2 align-items-end">
    <input type="hidden" name="status" value="{{ $status }}">
    <div class="col-md-4"><label class="form-label">Search</label><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Name or prayer need"></div>
    <div class="col-md-4">
        <label class="form-label">Church</label>
        <select name="church" class="form-select">
            <option value="">All my churches</option>
            @foreach($churches as $c)<option value="{{ $c->id }}" @selected((int) request('church') === $c->id)>{{ strtoupper($c->name) }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-2"><button class="btn btn-primary w-100"><i class="icofont icofont-filter"></i> Filter</button></div>
</form>

<div class="card prog-card"><div class="card-body">
@forelse($prayers as $p)
    @php $m = $p->member; $prayedNow = in_array($p->id, $prayedToday, true); @endphp
    <div class="pr-card">
        <div class="d-flex justify-content-between flex-wrap gap-2">
            <div>
                <strong>{{ $m ? trim($m->first_name . ' ' . $m->last_name) : 'Removed person' }}</strong>
                @if($m && $m->member_type === 'new_soul')<span class="badge bg-light text-dark">new soul</span>@endif
                <div class="text-muted small">{{ optional($p->church)->name }}@if($m && $m->phone) &middot; {{ $m->phone }}@endif @if($m && $m->location) &middot; {{ $m->location }}@endif</div>
            </div>
            <div class="text-end small">
                <span class="badge bg-{{ $p->prayed_count ? 'success' : 'warning' }}">Prayed {{ $p->prayed_count }} {{ $p->prayed_count === 1 ? 'time' : 'times' }}</span>
                <div class="text-muted">{{ $p->last_prayed_at ? 'last ' . $p->last_prayed_at->diffForHumans() : 'not prayed for yet' }}</div>
            </div>
        </div>
        <div class="pr-need">{{ $p->need }}</div>
        <div class="text-muted small">Added {{ $p->created_at->format('d M Y') }} by {{ trim(optional($p->requester)->first_name . ' ' . optional($p->requester)->last_name) ?: '-' }}</div>
        @if($p->outcome)<div class="small mt-1"><strong>Outcome:</strong> {{ $p->outcome }}</div>@endif

        <div class="d-flex gap-2 flex-wrap mt-2">
            @if($p->status === 'open')
                <form method="POST" action="{{ route('prayer-room.prayed', $p) }}" class="d-flex gap-2 flex-grow-1 flex-wrap">
                    @csrf
                    <input name="note" class="form-control form-control-sm" style="max-width:420px;" placeholder="Note (optional), e.g. Prayed with the intercessory team">
                    <button class="btn btn-sm {{ $prayedNow ? 'btn-outline-success' : 'btn-success' }}"><i class="icofont icofont-check"></i> {{ $prayedNow ? 'Prayed again' : 'I prayed' }}</button>
                </form>
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#prStatus" data-action="{{ route('prayer-room.status', $p) }}" data-status="answered" data-name="{{ optional($m)->first_name }}">Answered</button>
                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#prStatus" data-action="{{ route('prayer-room.status', $p) }}" data-status="closed" data-name="{{ optional($m)->first_name }}">Close</button>
            @else
                <form method="POST" action="{{ route('prayer-room.status', $p) }}">
                    @csrf <input type="hidden" name="status" value="open">
                    <button class="btn btn-sm btn-outline-primary">Reopen</button>
                </form>
            @endif
        </div>

        @if($p->logs->where('kind', '!=', 'added')->count())
            <details class="pr-log">
                <summary>Prayer history ({{ $p->logs->where('kind', '!=', 'added')->count() }})</summary>
                @foreach($p->logs->where('kind', '!=', 'added') as $log)
                    <div>{{ $log->created_at->format('d M H:i') }} &middot; {{ trim(optional($log->user)->first_name . ' ' . optional($log->user)->last_name) }} &middot; {{ \App\Models\PrayerLog::KINDS[$log->kind] ?? $log->kind }}@if($log->note): <em>{{ $log->note }}</em>@endif</div>
                @endforeach
            </details>
        @endif
    </div>
@empty
    <div class="prog-empty text-muted"><i class="icofont icofont-prayer"></i>
        {{ $status === 'open' ? 'Nobody is in the Prayer Room right now. Put a soul here from Follow-up ("Pray" button) or with the button above.' : 'Nothing here.' }}
    </div>
@endforelse
{{ $prayers->links() }}
</div></div>

</div>

<div class="modal fade" id="prAdd" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" action="{{ route('prayer-room.store') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Put someone in the Prayer Room</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label">Person</label>
                <select name="member_id" id="prPerson" class="form-select" required></select>
                <label class="form-label mt-3">What to pray for</label>
                <textarea name="need" class="form-control" rows="4" maxlength="1000" required placeholder="e.g. Healing for her mother; a job; to come to church and grow in faith"></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Add</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="prStatus" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" id="prStatusForm">
            @csrf
            <input type="hidden" name="status" id="prStatusValue">
            <div class="modal-header"><h5 class="modal-title" id="prStatusTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label">Note / testimony (optional)</label>
                <textarea name="note" class="form-control" rows="3" maxlength="1000"></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/select2/select2.full.min.js') }}"></script>
<script>
(function () {
    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#prPerson').select2({
            dropdownParent: jQuery('#prAdd'), width: '100%', placeholder: 'Type a name or phone', minimumInputLength: 2,
            ajax: { url: @json(route('prayer-room.candidates')), dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; } }
        });
    }
    document.getElementById('prStatus').addEventListener('show.bs.modal', function (e) {
        var b = e.relatedTarget;
        document.getElementById('prStatusForm').action = b.dataset.action;
        document.getElementById('prStatusValue').value = b.dataset.status;
        document.getElementById('prStatusTitle').textContent = (b.dataset.status === 'answered' ? 'Prayer answered for ' : 'Close prayer for ') + (b.dataset.name || '');
    });
})();
</script>
@endpush
