@extends('layouts.admin.master')

@section('title', $report ? 'Edit cell report' : 'My Cell Report')

@push('css')
@include('portal.programs.partials.styles')
<style>
    .cr-grid th, .cr-grid td { text-align: center; vertical-align: middle; }
    .cr-grid th:first-child, .cr-grid td:first-child { text-align: left; }
    .cr-grid input { max-width: 110px; margin: 0 auto; text-align: center; }
    .cr-total { font-weight: 700; color: #4b3fa7; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>{{ $report ? 'Edit cell report' : 'My Cell Report' }}</h3>
    @endslot
    <li class="breadcrumb-item">Cells</li>
    <li class="breadcrumb-item active">{{ $report ? 'Edit report' : 'My Cell Report' }}</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

@if($cells->isEmpty())
    <div class="card prog-card"><div class="card-body prog-empty text-muted">
        You are not a leader of any cell. The cell report is filled by the cell leader or assistant leader
        (set under Administration &gt; Cell System).
    </div></div>
@else
@php $r = $report; $v = fn ($k, $d = null) => old($k, $r ? $r->{$k} : $d); @endphp
<form method="POST" enctype="multipart/form-data" action="{{ $r ? route('cell-reports.update', $r) : route('cell-reports.store') }}" class="card prog-card mb-3">
    @csrf
    @if($r) @method('PUT') @endif
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Name of Cell <span class="text-danger">*</span></label>
                @if($r)
                    <input class="form-control" value="{{ $r->cell->name }} - {{ optional($r->cell->church)->name }}" disabled>
                @else
                    <select name="cell_group_id" class="form-select" required>
                        @foreach($cells as $c)
                            <option value="{{ $c->id }}" @selected((int) old('cell_group_id', $selectedCell) === $c->id)>{{ strtoupper($c->name) }} - {{ optional($c->church)->name }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
            <div class="col-md-6">
                <label class="form-label">Type of meeting <span class="text-danger">*</span></label>
                <select name="meeting_type" id="crType" class="form-select" required>
                    <option value="">Choose...</option>
                    @foreach(\App\Models\CellReport::TYPES as $k => $l)
                        <option value="{{ $k }}" @selected($v('meeting_type') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                <input name="meeting_type_other" id="crOther" class="form-control mt-2 {{ $v('meeting_type') === 'other' ? '' : 'd-none' }}" value="{{ $v('meeting_type_other') }}" placeholder="What kind of meeting?" maxlength="100">
            </div>
            <div class="col-md-3">
                <label class="form-label">Date of Cell Meeting <span class="text-danger">*</span></label>
                <input type="date" name="meeting_date" class="form-control" required max="{{ now()->toDateString() }}" value="{{ old('meeting_date', $r ? $r->meeting_date->toDateString() : now()->toDateString()) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Time of Meeting <span class="text-danger">*</span></label>
                <input type="time" name="meeting_time" class="form-control" required value="{{ old('meeting_time', $r ? substr($r->meeting_time, 0, 5) : '') }}">
            </div>
        </div>

        <div class="table-responsive mt-4">
        <table class="table table-bordered cr-grid">
            <thead class="table-light"><tr><th></th>@foreach(\App\Models\CellReport::PARTS as $pl)<th>{{ $pl }}</th>@endforeach<th>Total</th></tr></thead>
            <tbody>
            @foreach(\App\Models\CellReport::GROUPS as $g => $gl)
                <tr data-group="{{ $g }}">
                    <td><strong>{{ $gl }}</strong> <span class="text-danger">*</span></td>
                    @foreach(\App\Models\CellReport::PARTS as $p => $pl)
                        <td><input type="number" min="0" inputmode="numeric" name="{{ $g }}_{{ $p }}" class="form-control cr-n" required value="{{ $v($g . '_' . $p, 0) }}" aria-label="{{ $gl }} {{ $pl }}"></td>
                    @endforeach
                    <td class="cr-total">0</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Members who attended Midweek service in church <span class="text-danger">*</span></label>
                <input type="number" min="0" name="midweek_attendance" class="form-control" required value="{{ $v('midweek_attendance', 0) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">Members who attended Sunday Service in church</label>
                <input type="number" min="0" name="sunday_attendance" class="form-control" value="{{ $v('sunday_attendance') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label">Cell Meeting Offering <span class="text-danger">*</span></label>
                <input type="number" min="0" step="0.01" name="offering" class="form-control" required value="{{ $v('offering', 0) }}">
            </div>
            <div class="col-12">
                <label class="form-label">Remarkable happenings / Testimonies</label>
                <textarea name="testimonies" class="form-control" rows="4" maxlength="5000">{{ $v('testimonies') }}</textarea>
            </div>
            <div class="col-md-8">
                <label class="form-label">Attach a file <span class="text-muted">(optional, max 5 MB: CSV, TXT, PDF, Excel, ZIP, JPG, PNG, GIF, DOCX)</span></label>
                <input type="file" name="attachment" class="form-control" accept=".csv,.txt,.pdf,.xls,.xlsx,.zip,.jpg,.jpeg,.png,.gif,.docx">
                @if($r && $r->attachment_path)<div class="small mt-1">Current: <a href="{{ route('cell-reports.attachment', $r) }}">{{ $r->attachment_name }}</a> (choosing a new file replaces it)</div>@endif
            </div>
        </div>
    </div>
    <div class="card-footer text-end">
        @if($r)<a href="{{ route('cell-reports.show', $r) }}" class="btn btn-light">Cancel</a>@endif
        <button class="btn btn-primary"><i class="icofont icofont-paper-plane"></i> {{ $r ? 'Save report' : 'Submit report' }}</button>
    </div>
</form>

@if($recent->count())
<div class="card prog-card"><div class="card-body">
    <p class="modal-section-label">Reports sent for my cell{{ $cells->count() > 1 ? 's' : '' }}</p>
    <div class="table-responsive">
    <table class="table prog-table align-middle">
        <thead><tr><th>Date</th><th>Cell</th><th>Meeting</th><th>Attendance</th><th>First timers</th><th>New converts</th><th>Offering</th><th></th></tr></thead>
        <tbody>
        @foreach($recent as $rep)
            <tr>
                <td class="text-nowrap">{{ $rep->meeting_date->format('D d M Y') }}</td>
                <td>{{ optional($rep->cell)->name }}</td>
                <td>{{ $rep->typeLabel() }}</td>
                <td>{{ $rep->total('attendance') }}</td>
                <td>{{ $rep->total('first_timers') }}</td>
                <td>{{ $rep->total('new_converts') }}</td>
                <td>{{ number_format($rep->offering) }}</td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('cell-reports.show', $rep) }}" class="btn btn-sm btn-outline-primary">View</a>
                    @if($canEdit($rep))<a href="{{ route('cell-reports.edit', $rep) }}" class="btn btn-sm btn-outline-secondary">Edit</a>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div></div>
@endif
@endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var type = document.getElementById('crType'), other = document.getElementById('crOther');
    if (type) type.addEventListener('change', function () { other.classList.toggle('d-none', type.value !== 'other'); other.required = type.value === 'other'; });
    function sum() {
        document.querySelectorAll('tr[data-group]').forEach(function (tr) {
            var t = 0; tr.querySelectorAll('.cr-n').forEach(function (i) { t += parseInt(i.value, 10) || 0; });
            tr.querySelector('.cr-total').textContent = t;
        });
    }
    document.querySelectorAll('.cr-n').forEach(function (i) { i.addEventListener('input', sum); i.addEventListener('focus', function () { if (i.value === '0') i.select(); }); });
    sum();
})();
</script>
@endpush
