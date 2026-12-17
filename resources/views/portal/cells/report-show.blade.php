@extends('layouts.admin.master')

@section('title', 'Cell report')

@push('css')
@include('portal.programs.partials.styles')
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Cell report</h3>
    @endslot
    <li class="breadcrumb-item">Cells</li>
    <li class="breadcrumb-item active">{{ $report->cell->name }} - {{ $report->meeting_date->format('d M Y') }}</li>
@endcomponent

<div class="container-fluid">
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="card prog-card"><div class="card-body">
    <div class="d-flex justify-content-between flex-wrap gap-2">
        <div>
            <h5 class="mb-1">{{ strtoupper($report->cell->name) }} <small class="text-muted">{{ optional($report->church)->name }}</small></h5>
            <div>{{ $report->typeLabel() }} &middot; {{ $report->meeting_date->format('l d M Y') }} at {{ substr($report->meeting_time, 0, 5) }}</div>
            <div class="text-muted small">Sent {{ $report->created_at->format('d M Y H:i') }} by {{ trim(optional($report->submitter)->first_name . ' ' . optional($report->submitter)->last_name) }}@if($report->updated_by && $report->updated_at->ne($report->created_at)) &middot; changed {{ $report->updated_at->format('d M Y H:i') }}@endif</div>
        </div>
        <div class="d-flex gap-2 align-items-start">
            @if($canEdit)<a href="{{ route('cell-reports.edit', $report) }}" class="btn btn-outline-primary btn-sm">Edit</a>@endif
            <a href="{{ url()->previous() }}" class="btn btn-light btn-sm">Back</a>
        </div>
    </div>

    <div class="table-responsive mt-3">
    <table class="table table-bordered text-center" style="max-width:720px;">
        <thead class="table-light"><tr><th class="text-start"></th>@foreach(\App\Models\CellReport::PARTS as $pl)<th>{{ $pl }}</th>@endforeach<th>Total</th></tr></thead>
        <tbody>
        @foreach(\App\Models\CellReport::GROUPS as $g => $gl)
            <tr><td class="text-start">{{ $gl }}</td>@foreach(array_keys(\App\Models\CellReport::PARTS) as $p)<td>{{ $report->{$g . '_' . $p} }}</td>@endforeach<td><strong>{{ $report->total($g) }}</strong></td></tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div class="row g-3">
        <div class="col-md-4"><div class="text-muted small">Midweek service (members)</div><strong>{{ $report->midweek_attendance }}</strong></div>
        <div class="col-md-4"><div class="text-muted small">Sunday service (members)</div><strong>{{ $report->sunday_attendance ?? '-' }}</strong></div>
        <div class="col-md-4"><div class="text-muted small">Offering</div><strong>{{ number_format($report->offering, 2) }}</strong></div>
        <div class="col-12"><div class="text-muted small">Remarkable happenings / Testimonies</div><div style="white-space:pre-line;">{{ $report->testimonies ?: '-' }}</div></div>
        @if($report->attachment_path)
            <div class="col-12"><div class="text-muted small">Attachment</div><a href="{{ route('cell-reports.attachment', $report) }}"><i class="icofont icofont-download"></i> {{ $report->attachment_name }}</a></div>
        @endif
    </div>
</div></div>
</div>
@endsection
