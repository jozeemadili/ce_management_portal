@extends('layouts.admin.master')

@section('title', 'SMS recipients')

@push('css')
@include('portal.programs.partials.styles')
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>SMS recipients</h3>
    @endslot
    <li class="breadcrumb-item">Communication</li>
    <li class="breadcrumb-item"><a href="{{ route('general-sms.index') }}">General SMS</a></li>
    <li class="breadcrumb-item active">Recipients</li>
@endcomponent

<div class="container-fluid">

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

@php
    $labels = \App\Models\SmsBroadcastRecipient::STATUS_LABELS;
    $colors = ['queued' => 'secondary', 'sent' => 'info', 'pending' => 'warning', 'delivered' => 'success', 'undelivered' => 'danger', 'failed' => 'danger'];
@endphp

<div class="card prog-card mb-3"><div class="card-body">
    <div class="d-flex justify-content-between flex-wrap gap-2">
        <div>
            <strong>{{ $broadcast->audience['label'] ?? '' }}</strong>
            <div class="text-muted small">{{ $broadcast->created_at->format('d M Y H:i') }} &middot; sent by {{ trim(optional($broadcast->sender)->first_name . ' ' . optional($broadcast->sender)->last_name) }}</div>
        </div>
        <form method="POST" action="{{ route('general-sms.check', $broadcast) }}">
            @csrf
            <button class="btn btn-outline-primary btn-sm"><i class="icofont icofont-refresh"></i> Check delivery now</button>
        </form>
    </div>
    <div class="border rounded p-2 mt-2" style="white-space:pre-line; font-size:.9rem;">{{ $broadcast->message }}</div>
    <div class="mt-2 small text-muted">
        Delivery is checked with the SMS provider automatically every 10 minutes for 3 days (it is known from about 5 minutes after sending).
        "Sent" = accepted by the provider; "Delivered" = reached the phone.
    </div>
</div></div>

<ul class="nav nav-pills mb-3 flex-wrap">
    <li class="nav-item"><a class="nav-link {{ !$status ? 'active' : '' }}" href="{{ route('general-sms.show', $broadcast) }}">All <span class="badge bg-light text-dark">{{ $broadcast->recipients }}</span></a></li>
    @foreach($labels as $k => $l)
        @if(($counts[$k] ?? 0) > 0)
            <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('general-sms.show', [$broadcast, 'status' => $k]) }}">{{ $l }} <span class="badge bg-{{ $colors[$k] }}">{{ $counts[$k] }}</span></a></li>
        @endif
    @endforeach
</ul>

<div class="card prog-card"><div class="card-body">
    <form method="GET" class="row g-2 mb-3">
        @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
        <div class="col-md-5"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name or phone"></div>
        <div class="col-md-2"><button class="btn btn-primary w-100"><i class="icofont icofont-search"></i> Search</button></div>
    </form>
    <div class="table-responsive">
        <table class="table prog-table align-middle">
            <thead><tr><th>Name</th><th>Phone</th><th>Message received</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($people as $p)
                <tr>
                    <td>{{ $p->name }}</td>
                    <td class="text-nowrap">{{ $p->phone }}</td>
                    <td style="white-space:pre-line; font-size:.85rem; max-width:480px;">{{ $p->message }}</td>
                    <td>
                        <span class="badge bg-{{ $colors[$p->status] ?? 'secondary' }}">{{ $labels[$p->status] ?? $p->status }}</span>
                        @if($p->error)<div class="text-danger small">{{ $p->error }}</div>@endif
                        @if($p->checked_at)<div class="text-muted small">checked {{ $p->checked_at->diffForHumans() }}</div>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">Nobody here.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $people->links() }}
</div></div>

</div>
@endsection
