@extends('layouts.admin.master')

@section('title', 'My Bible Class')

@push('css')
@include('portal.programs.partials.styles')
<style>
    .fc-cell { text-align: center; }
    .fc-cell input[type=checkbox] { width: 1.2rem; height: 1.2rem; }
    .fc-cell input[type=date] { width: 128px; font-size: .75rem; margin: 4px auto 0; }
    .fc-row-done { background: #f1fbf5; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>My Bible Class</h3>
    @endslot
    <li class="breadcrumb-item">Foundation School</li>
    <li class="breadcrumb-item active">{{ optional($current)->name ?? 'My Bible Class' }}</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

@if(!$current)
    <div class="card prog-card"><div class="card-body prog-empty text-muted">You do not teach a Bible class yet. Your pastor adds you as Teacher under Administration &gt; Bible Classes.</div></div>
@else
    @if($classes->count() > 1)
        <ul class="nav nav-pills mb-3 flex-wrap">
            @foreach($classes as $c)
                <li class="nav-item"><a class="nav-link {{ $c->id === $current->id ? 'active' : '' }}" href="{{ route('bible-classes.mine', ['class' => $c->id]) }}">{{ $c->name }} @if($c->status === 'finished')<small>(finished)</small>@endif</a></li>
            @endforeach
        </ul>
    @endif

    <div class="card prog-card mb-3"><div class="card-body">
        <h5 class="mb-1">{{ $current->name }} <small class="text-muted">{{ optional($current->church)->name }}</small></h5>
        <div class="small text-muted">{{ $current->description }} @if($teachers->count()) &middot; Teacher{{ $teachers->count() > 1 ? 's' : '' }}: {{ $teachers->map(fn ($t) => trim($t->first_name . ' ' . $t->last_name))->implode(', ') }}@endif</div>
        <div class="small mt-1">Tick the classes each student has completed (with the date) and press Save on their row. Finishing all {{ \App\Models\MemberFoundationClass::TOTAL }} makes a new soul a member.</div>
    </div></div>

    <div class="card prog-card"><div class="card-body">
    @if($students->isEmpty())
        <div class="prog-empty text-muted">No students in this class yet.</div>
    @else
    <div class="table-responsive">
    <table class="table prog-table align-middle">
        <thead><tr><th>Student</th>@php $lessonTitles = \App\Services\BibleClasses::lessonTitles(); @endphp@for($no = 1; $no <= \App\Models\MemberFoundationClass::TOTAL; $no++)<th class="text-center" title="{{ $lessonTitles[$no] ?? '' }}">Class {{ $no }}<div class="small fw-normal text-muted" style="max-width:120px;white-space:normal;">{{ $lessonTitles[$no] ?? '' }}</div></th>@endfor<th></th></tr></thead>
        <tbody>
        @foreach($students as $s)
            @php $done = $s->foundationClasses->keyBy('class_no'); $formId = 'fc' . $s->id; @endphp
            <tr class="{{ $done->count() >= \App\Models\MemberFoundationClass::TOTAL ? 'fc-row-done' : '' }}">
                <td>
                    <strong>{{ trim($s->first_name . ' ' . $s->last_name) }}</strong>
                    @if($s->member_type === 'new_soul')<span class="badge bg-light text-dark">new soul</span>@endif
                    <div class="small text-muted">{{ $s->phone }} &middot; {{ $done->count() }}/{{ \App\Models\MemberFoundationClass::TOTAL }}</div>
                </td>
                @for($no = 1; $no <= \App\Models\MemberFoundationClass::TOTAL; $no++)
                    @php $c = $done->get($no); @endphp
                    <td class="fc-cell">
                        <input type="checkbox" class="form-check-input fc-tick" form="{{ $formId }}" name="classes[{{ $no }}][done]" value="1" @checked($c)>
                        <input type="date" class="form-control form-control-sm fc-date" form="{{ $formId }}" name="classes[{{ $no }}][date]" max="{{ now()->toDateString() }}" value="{{ $c && $c->completed_on ? $c->completed_on->toDateString() : '' }}">
                    </td>
                @endfor
                <td>
                    <form id="{{ $formId }}" method="POST" action="{{ route('bible-classes.progress', [$current->id, $s->id]) }}">@csrf</form>
                    <button class="btn btn-sm btn-primary" form="{{ $formId }}">Save</button>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
    </div></div>
@endif
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.fc-cell').forEach(function (cell) {
    var tick = cell.querySelector('.fc-tick'), date = cell.querySelector('.fc-date');
    tick.addEventListener('change', function () { if (tick.checked && !date.value) date.value = new Date().toLocaleDateString('en-CA'); if (!tick.checked) date.value = ''; });
    date.addEventListener('change', function () { if (date.value) tick.checked = true; });
});
</script>
@endpush
