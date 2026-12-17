@extends('layouts.admin.master')

@section('title', 'Removed souls')

@push('css')
@include('portal.programs.partials.styles')
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Removed souls</h3>
    @endslot
    <li class="breadcrumb-item">Evangelism</li>
    <li class="breadcrumb-item"><a href="{{ route('invitees.index') }}">Follow-up</a></li>
    <li class="breadcrumb-item active">Removed souls</li>
@endcomponent

<div class="container-fluid">

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="alert alert-light border small">
    Souls taken off follow-up are kept here. They are left out of follow-up lists and souls counts. Restore puts them back on follow-up.
</div>

<form method="GET" class="prog-filter-bar row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label">Search</label><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Name, phone or reason"></div>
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
<div class="table-responsive">
<table class="table prog-table align-middle">
    <thead><tr><th>Soul</th><th>Church</th><th>Won by</th><th>Removed</th><th>Reason</th><th></th></tr></thead>
    <tbody>
    @forelse($souls as $s)
        <tr>
            <td><strong>{{ trim($s->first_name . ' ' . $s->last_name) }}</strong><div class="text-muted small">{{ $s->phone ?: '-' }}</div></td>
            <td class="small">{{ optional($s->church)->name }}</td>
            <td class="small">{{ $s->invitedByMember ? trim($s->invitedByMember->first_name . ' ' . $s->invitedByMember->last_name) : ($s->invited_by ?: '-') }}</td>
            <td class="small text-nowrap">{{ $s->removed_at->format('d M Y') }}<div class="text-muted">{{ trim(optional($removers->get($s->removed_by))->first_name . ' ' . optional($removers->get($s->removed_by))->last_name) }}</div></td>
            <td class="small">{{ $s->removed_reason }}</td>
            <td class="text-end">
                <form method="POST" action="{{ route('invitees.restore', $s->id) }}" onsubmit="return confirm('Put {{ addslashes($s->first_name) }} back on follow-up?')">
                    @csrf <button class="btn btn-sm btn-outline-primary">Restore</button>
                </form>
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-muted">No removed souls.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $souls->links() }}
</div></div>
</div>
@endsection
