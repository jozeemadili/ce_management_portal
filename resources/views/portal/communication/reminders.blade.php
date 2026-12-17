@extends('layouts.admin.master')

@section('title', 'SMS Reminders')

@push('css')
@include('portal.programs.partials.styles')
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>SMS Reminders</h3>
    @endslot
    <li class="breadcrumb-item">Communication</li>
    <li class="breadcrumb-item active">SMS Reminders</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="card prog-card mb-3"><div class="card-body">
    <p class="modal-section-label">Automatic and reminder SMS</p>
    <div class="row g-2">
        @foreach($templates as $t)
            <div class="col-md-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong style="font-size:.85rem;">{{ $t['label'] }}</strong>
                        <span class="badge {{ $t['active'] ? 'bg-success' : 'bg-secondary' }}">{{ $t['active'] ? 'On' : 'No template' }}</span>
                    </div>
                    <div class="text-muted" style="font-size:.75rem;">{{ $t['help'] }}</div>
                </div>
            </div>
        @endforeach
    </div>
    @menuVisible('programs.sms')
    <a href="{{ route('program-sms.index') }}" class="btn btn-sm btn-outline-primary mt-2">Edit SMS Templates</a>
    @endmenuVisible
</div></div>

<div class="card prog-card mb-3"><div class="card-body">
    <p class="modal-section-label">Program reminders</p>
    <p class="text-muted small">Active and upcoming programs. "Send reminder" texts everyone registered, using the Reminder template.</p>
    @if($programs->count())
    <div class="table-responsive">
        <table class="table prog-table align-middle">
            <thead><tr><th>Program</th><th>When</th><th class="text-end">Registered</th><th>Last reminder</th><th></th></tr></thead>
            <tbody>
            @foreach($programs as $p)
                @php $last = $lastReminders->get($p->id); $v = $last->new_values ?? []; @endphp
                <tr>
                    <td><strong>{{ $p->name }}</strong><div class="text-muted small">{{ $p->scope === 'global' ? 'All churches' : strtoupper(optional($p->church)->name) }}</div></td>
                    <td class="small">{{ $p->is_recurring ? 'Recurring' : optional($p->start_date)->format('d M Y') }}{{ !$p->is_recurring && $p->end_date && !$p->end_date->equalTo($p->start_date) ? ' - ' . $p->end_date->format('d M Y') : '' }}</td>
                    <td class="text-end">{{ number_format($p->registered_count) }}</td>
                    <td class="small">
                        @if($last)
                            {{ $last->created_at->format('d M Y H:i') }}
                            <div class="text-muted">{{ isset($v['skipped_reason']) ? $v['skipped_reason'] : (($v['sent'] ?? 0) . ' sent' . (($v['failed'] ?? 0) ? ', ' . $v['failed'] . ' failed' : '')) }} &middot; {{ trim(optional($last->actor)->first_name . ' ' . optional($last->actor)->last_name) }}</div>
                        @else
                            <span class="text-muted">Never</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('program-sms.remind', $p) }}" onsubmit="return confirm('Send the reminder SMS to {{ $p->registered_count }} registered {{ $p->registered_count === 1 ? 'person' : 'people' }} of {{ addslashes($p->name) }}?')">
                            @csrf
                            <button class="btn btn-sm btn-primary" @disabled(!$p->registered_count)><i class="icofont icofont-paper-plane"></i> Send reminder</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @else
        <div class="text-muted small">No active or upcoming programs.</div>
    @endif
</div></div>

<div class="card prog-card mb-3"><div class="card-body">
    <p class="modal-section-label">SMS sent recently</p>
    @if($activity->count())
    <div class="table-responsive">
        <table class="table prog-table align-middle">
            <thead><tr><th>When</th><th>Type</th><th>To</th><th>Result</th><th>By</th></tr></thead>
            <tbody>
            @foreach($activity as $a)
                <tr>
                    <td class="small">{{ $a['when']->format('d M Y H:i') }}</td>
                    <td><span class="badge bg-light text-dark">{{ $a['kind'] }}</span></td>
                    <td class="small">{{ $a['what'] }}</td>
                    <td class="small">{{ $a['result'] }}</td>
                    <td class="small">{{ trim(optional($a['by'])->first_name . ' ' . optional($a['by'])->last_name) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @else
        <div class="text-muted small">No SMS sent yet.</div>
    @endif
</div></div>

</div>
@endsection
