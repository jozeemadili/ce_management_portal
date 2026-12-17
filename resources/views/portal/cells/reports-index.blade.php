@extends('layouts.admin.master')

@section('title', 'Cell Reports')

@push('css')
@include('portal.programs.partials.styles')
<style>
    .cr-missing { background: #fff6f6; }
    .cr-sub { font-size: .78rem; color: #6b7280; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Cell Reports</h3>
    @endslot
    <li class="breadcrumb-item">Administration</li>
    <li class="breadcrumb-item active">Cell Reports</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<form method="GET" class="prog-filter-bar row g-2 align-items-end">
    <div class="col-md-3">
        <label class="form-label">Period</label>
        <select name="period" class="form-select" onchange="document.getElementById('crCustom').classList.toggle('d-none', this.value !== 'custom'); if (this.value !== 'custom') this.form.submit()">
            @foreach($periods as $k => $l)<option value="{{ $k }}" @selected($period === $k)>{{ $l }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-3 {{ $period === 'custom' ? '' : 'd-none' }}" id="crCustom">
        <div class="row g-1">
            <div class="col-6"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}"></div>
            <div class="col-6"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}"></div>
        </div>
    </div>
    <div class="col-md-2">
        <label class="form-label">Church</label>
        <select name="church" class="form-select" onchange="this.form.submit()">
            <option value="">All my churches</option>
            @foreach($churches as $c)<option value="{{ $c->id }}" @selected((int) request('church') === $c->id)>{{ strtoupper($c->name) }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label class="form-label">Meeting type</label>
        <select name="type" class="form-select" onchange="this.form.submit()">
            <option value="">Any</option>
            @foreach(\App\Models\CellReport::TYPES as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-2 d-flex gap-1">
        <button class="btn btn-primary flex-grow-1"><i class="icofont icofont-filter"></i></button>
        <a class="btn btn-outline-secondary" title="Download CSV" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}"><i class="icofont icofont-download"></i></a>
    </div>
</form>

<p class="text-muted small mb-2">{{ $periodLabel }}: {{ $from->format('d M Y') }} - {{ $to->format('d M Y') }}</p>

<div class="row">
    @foreach([
        ['Cells', $totals['cells'], 'bg-3', 'icofont-users-alt-3', null],
        ['Reported', $totals['submitted'], 'bg-1', 'icofont-check-circled', 'submitted'],
        ['Not reported', $totals['missing'], 'bg-4', 'icofont-warning', 'missing'],
        ['Attendance', $totals['attendance']['total'], 'bg-6', 'icofont-people', null],
        ['First timers', $totals['first_timers']['total'], 'bg-2', 'icofont-ui-user', null],
        ['New converts', $totals['new_converts']['total'], 'bg-5', 'icofont-heart-alt', null],
        ['Holy Spirit infilling', $totals['holy_ghost']['total'], 'bg-3', 'icofont-fire-burn', null],
        ['Offering', number_format($totals['offering']), 'bg-1', 'icofont-money', null],
    ] as [$label, $value, $bg, $icon, $filter])
        <div class="col-6 col-xl-3 mb-3">
            <a class="card prog-stat-card text-decoration-none {{ $filter && $show === $filter ? 'border border-primary' : '' }}" @if($filter) href="{{ request()->fullUrlWithQuery(['show' => $show === $filter ? null : $filter]) }}" @endif>
                <div class="stat-body">
                    <div class="prog-stat-icon {{ $bg }}"><i class="icofont {{ $icon }}"></i></div>
                    <div><p class="prog-stat-value">{{ $value }}</p><p class="prog-stat-label">{{ $label }}</p></div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="card prog-card"><div class="card-body">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
        <p class="modal-section-label mb-0">
            {{ $show === 'missing' ? 'Cells that have not reported' : ($show === 'submitted' ? 'Cells that reported' : 'All cells (not reported first)') }}
            &middot; {{ $rows->count() }}
        </p>
        @if($totals['missing'])
            <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#crRemind"><i class="icofont icofont-paper-plane"></i> SMS leaders who have not reported ({{ $totals['missing'] }} cells)</button>
        @endif
    </div>
    <div class="table-responsive">
    <table class="table prog-table align-middle">
        <thead><tr><th>Cell</th><th>Leader(s)</th><th>Status</th><th>Meetings reported</th><th class="text-end">Attendance</th><th class="text-end">First timers</th><th class="text-end">Converts</th><th class="text-end">Offering</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            @php $reps = $row['reports']; @endphp
            <tr class="{{ $reps->isEmpty() ? 'cr-missing' : '' }}">
                <td><strong>{{ strtoupper($row['cell']->name) }}</strong><div class="cr-sub">{{ optional($row['cell']->church)->name }}</div></td>
                <td class="small">
                    @forelse($row['leaders'] as $m)
                        <div>{{ trim($m->first_name . ' ' . $m->last_name) }} @if($m->phone)<span class="text-muted">{{ $m->phone }}</span>@endif</div>
                    @empty
                        <span class="text-warning">No leader set</span>
                    @endforelse
                </td>
                <td>
                    @if($reps->isEmpty())
                        <span class="badge bg-danger">Not reported</span>
                    @else
                        <span class="badge bg-success">Reported</span>
                    @endif
                </td>
                <td class="small">
                    @foreach($reps as $rep)
                        <div><a href="{{ route('cell-reports.show', $rep) }}">{{ $rep->meeting_date->format('D d M') }} - {{ $rep->typeLabel() }}</a> <span class="text-muted">by {{ optional($rep->submitter)->first_name }}</span></div>
                    @endforeach
                    @if($reps->isEmpty())
                        <a href="{{ route('cell-reports.mine', ['cell' => $row['cell']->id]) }}" class="small">Fill it for them</a>
                    @endif
                </td>
                <td class="text-end">{{ $reps->isEmpty() ? '-' : $reps->sum(fn ($r) => $r->total('attendance')) }}</td>
                <td class="text-end">{{ $reps->isEmpty() ? '-' : $reps->sum(fn ($r) => $r->total('first_timers')) }}</td>
                <td class="text-end">{{ $reps->isEmpty() ? '-' : $reps->sum(fn ($r) => $r->total('new_converts')) }}</td>
                <td class="text-end">{{ $reps->isEmpty() ? '-' : number_format($reps->sum('offering')) }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-muted">No cells here.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div></div>
</div>

<div class="modal fade" id="crRemind" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" action="{{ route('cell-reports.remind') }}" onsubmit="return confirm('Send this SMS to the leaders of cells that have not reported?')">
            @csrf
            <input type="hidden" name="period" value="{{ $period }}">
            <input type="hidden" name="from" value="{{ $from->toDateString() }}">
            <input type="hidden" name="to" value="{{ $to->toDateString() }}">
            <input type="hidden" name="church" value="{{ request('church') }}">
            <div class="modal-header"><h5 class="modal-title">Remind cell leaders</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="small text-muted">Goes to the leaders and assistant leaders of the {{ $totals['missing'] }} cells with no report for {{ mb_strtolower($periodLabel) }}. {first_name} = their name, {period} = the period.</p>
                <textarea name="message" class="form-control" rows="4" maxlength="612" required>Dear {first_name}, please send your cell report for {period} on the My Church app or portal (My Cell Report). God bless you!</textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Send reminder</button></div>
        </form>
    </div>
</div>
@endsection
