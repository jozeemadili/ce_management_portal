@extends('layouts.admin.master')

@section('title', 'Ministry Years')

@push('css')
@include('portal.programs.partials.styles')
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Ministry Years</h3>
    @endslot
    <li class="breadcrumb-item">Administration</li>
    <li class="breadcrumb-item active">Ministry Years</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="alert alert-light border small">
    Dashboards, souls counts and rankings, and cell reports show the <strong>current ministry year</strong> unless another period is chosen.
    When the year ends, press <em>Close year and start next</em>: the year is archived (still viewable by choosing it in the period list)
    and counts start afresh. Members, cells and departments are not changed.
    @if(!$current)<br><strong class="text-warning">No ministry year is set up yet, so "This calendar year" is used.</strong>@endif
</div>

<div class="row">
<div class="col-xl-8 mb-3">
<div class="card prog-card"><div class="card-body">
<div class="table-responsive">
<table class="table prog-table align-middle">
    <thead><tr><th>Year</th><th>Dates</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    @forelse($years as $y)
        <tr>
            <td><strong>{{ $y->name }}</strong></td>
            <td class="small">{{ $y->dates() }}</td>
            <td>
                <span class="badge bg-{{ ['current' => 'success', 'archived' => 'secondary', 'upcoming' => 'info'][$y->status] }}">{{ \App\Models\MinistryYear::STATUSES[$y->status] }}</span>
                @if($y->closed_at)<div class="text-muted small">closed {{ $y->closed_at->format('d M Y') }}</div>@endif
                @if($y->status === 'current' && now()->gt($y->ends_on))<div class="text-danger small">Ended {{ $y->ends_on->diffForHumans() }}: close it to start the next.</div>@endif
            </td>
            <td class="text-end">
                <div class="d-flex gap-1 justify-content-end flex-wrap">
                @if($y->status === 'current')
                    <form method="POST" action="{{ route('ministry-years.close', $y) }}" onsubmit="return confirm('Close {{ $y->name }} and start the next ministry year? Dashboards and reports will start afresh (this year stays viewable).')">
                        @csrf <button class="btn btn-sm btn-warning">Close year and start next</button>
                    </form>
                @elseif($y->status === 'upcoming')
                    <form method="POST" action="{{ route('ministry-years.current', $y) }}" onsubmit="return confirm('Make {{ $y->name }} the current year? The current one will be closed.')">
                        @csrf <button class="btn btn-sm btn-outline-primary">Make current</button>
                    </form>
                    <form method="POST" action="{{ route('ministry-years.destroy', $y) }}" onsubmit="return confirm('Delete {{ $y->name }}?')">
                        @csrf @method('DELETE') <button class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                @endif
                @if($y->status !== 'archived')
                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#myEdit{{ $y->id }}">Edit</button>
                @endif
                </div>
            </td>
        </tr>
        @if($y->status !== 'archived')
        <tr class="collapse" id="myEdit{{ $y->id }}"><td colspan="4">
            <form method="POST" action="{{ route('ministry-years.update', $y) }}" class="row g-2 align-items-end">
                @csrf @method('PUT')
                <div class="col-md-3"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ $y->name }}" required></div>
                <div class="col-md-3"><label class="form-label">Starts</label><input type="date" name="starts_on" class="form-control" value="{{ $y->starts_on->toDateString() }}" required></div>
                <div class="col-md-3"><label class="form-label">Ends</label><input type="date" name="ends_on" class="form-control" value="{{ $y->ends_on->toDateString() }}" required></div>
                <div class="col-md-3"><button class="btn btn-primary w-100">Save</button></div>
            </form>
        </td></tr>
        @endif
    @empty
        <tr><td colspan="4" class="text-muted">No ministry years yet. Add the current one on the right.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
</div></div>
</div>

<div class="col-xl-4 mb-3">
<form method="POST" action="{{ route('ministry-years.store') }}" class="card prog-card"><div class="card-body">
    @csrf
    <p class="modal-section-label">Add a ministry year</p>
    <label class="form-label">Name</label>
    <input name="name" class="form-control mb-2" value="{{ old('name', $suggest['name']) }}" required placeholder="e.g. 2026/2027">
    <label class="form-label">Starts</label>
    <input type="date" name="starts_on" class="form-control mb-2" value="{{ old('starts_on', $suggest['starts_on']) }}" required>
    <label class="form-label">Ends</label>
    <input type="date" name="ends_on" class="form-control mb-3" value="{{ old('ends_on', $suggest['ends_on']) }}" required>
    <button class="btn btn-primary w-100">Add</button>
    <div class="text-muted small mt-2">If no year is current and today is inside these dates, it becomes the current year.</div>
</div></form>
</div>
</div>
</div>
@endsection
