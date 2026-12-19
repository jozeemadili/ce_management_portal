@extends('layouts.admin.master')

@section('title', 'Bible Classes')

@push('css')
@include('portal.programs.partials.styles')
<link rel="stylesheet" type="text/css" href="{{ asset('assets/css/select2.css') }}">
<style>
    .select2-container .select2-selection--single { height: 40px; border-radius: 8px; border-color: #e2e6ee; display: flex; align-items: center; }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height: 40px; }
    .bc-bar { height: 6px; background: #eef0f3; border-radius: 4px; overflow: hidden; }
    .bc-bar span { display: block; height: 100%; background: #0f9d58; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Bible Classes</h3>
    @endslot
    <li class="breadcrumb-item">Administration</li>
    <li class="breadcrumb-item active">Bible Classes</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="alert alert-light border small">
    Foundation School classes of each church. Add a <strong>Teacher</strong> (and assistant) and the <strong>Students</strong>.
    Teachers get <em>My Bible Class</em> (portal and app) where they tick classes 1-{{ \App\Models\MemberFoundationClass::TOTAL }} for each student.
    A new soul who finishes all classes becomes a member, as in Follow-up.
</div>

<div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
    <form method="GET" class="d-flex gap-2 flex-wrap">
        <select name="church" class="form-select" style="max-width:260px;" onchange="this.form.submit()">
            <option value="">All my churches</option>
            @foreach($churches as $c)<option value="{{ $c->id }}" @selected((int) request('church') === $c->id)>{{ strtoupper($c->name) }}</option>@endforeach
        </select>
        <select name="status" class="form-select" style="max-width:180px;" onchange="this.form.submit()">
            @foreach(['active' => 'Active classes', 'finished' => 'Finished classes', 'all' => 'All classes'] as $k => $l)<option value="{{ $k }}" @selected(request('status', 'active') === $k)>{{ $l }}</option>@endforeach
        </select>
    </form>
    <div class="d-flex gap-2">
        @if(auth()->user()->role === 'ADMIN')
        <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#bcSettings"><i class="icofont icofont-gear"></i> Settings</button>
        @endif
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bcNew"><i class="icofont icofont-plus"></i> New class</button>
    </div>
</div>

<div class="card prog-card"><div class="card-body">
<div class="table-responsive">
<table class="table prog-table align-middle">
    <thead><tr><th>Class</th><th>Church</th><th>Teacher(s)</th><th>Students</th><th>Progress</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    @forelse($classes as $bc)
        @php
            $teachers = $bc->members->filter(fn ($m) => in_array($m->pivot->role, \App\Models\BibleClass::TEACHER_ROLES, true));
            $students = $bc->members->where('pivot.role', 'STUDENT');
            $total = \App\Models\MemberFoundationClass::TOTAL;
            $finished = $students->filter(fn ($s) => $s->foundation_clases === 'yes' || $s->foundationClasses->count() >= $total)->count();
            $pct = $students->count() ? (int) round($students->sum(fn ($s) => min($total, $s->foundationClasses->count())) * 100 / ($students->count() * $total)) : 0;
        @endphp
        <tr>
            <td><strong>{{ $bc->name }}</strong> @if($bc->status === 'finished')<span class="badge bg-secondary">finished</span>@endif<div class="small text-muted">{{ $bc->description }}</div></td>
            <td class="small">{{ optional($bc->church)->name }}</td>
            <td class="small">
                @forelse($teachers as $t)<div>{{ trim($t->first_name . ' ' . $t->last_name) }} @if($t->pivot->role === 'ASSISTANT_TEACHER')<span class="text-muted">(assistant)</span>@endif</div>@empty<span class="text-warning">No teacher yet</span>@endforelse
            </td>
            <td>{{ $students->count() }}<div class="small text-muted">{{ $finished }} finished</div></td>
            <td style="min-width:120px;"><div class="bc-bar"><span style="width: {{ $pct }}%"></span></div><div class="small text-muted">{{ $pct }}%</div></td>
            <td class="text-end">
                <div class="d-flex gap-1 justify-content-end flex-wrap">
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#viewBibleClassMembers{{ $bc->id }}">People</button>
                    <a href="{{ route('bible-classes.mine', ['class' => $bc->id]) }}" class="btn btn-sm btn-outline-success">Progress</a>
                    <form method="POST" action="{{ route('bible-classes.status', $bc) }}">
                        @csrf <input type="hidden" name="status" value="{{ $bc->status === 'active' ? 'finished' : 'active' }}">
                        <button class="btn btn-sm btn-outline-secondary">{{ $bc->status === 'active' ? 'Mark finished' : 'Reopen' }}</button>
                    </form>
                </div>
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-muted">No classes yet. Press "New class".</td></tr>
    @endforelse
    </tbody>
</table>
</div>
</div></div>

@foreach($classes as $bc)
    @include('portal.partials.group-manage-modal', ['kind' => 'bible_class', 'group' => $bc, 'prefix' => 'bible-classes', 'modalId' => 'viewBibleClassMembers' . $bc->id, 'siblings' => $siblingsByChurch->get($bc->church_id, collect())])
@endforeach

<div class="modal fade" id="bcNew" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" action="{{ route('bible-classes.store') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title">New Bible class</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label">Church</label>
                <select name="church_id" class="form-select mb-2" required>
                    @foreach($churches as $c)<option value="{{ $c->id }}" @selected((int) request('church') === $c->id)>{{ strtoupper($c->name) }}</option>@endforeach
                </select>
                <label class="form-label">Class name</label>
                <select name="name" class="form-select mb-2" required>
                    @foreach($settings['class_names'] as $n)<option value="{{ $n }}" @selected(old('name') === $n)>{{ $n }}</option>@endforeach
                </select>
                <label class="form-label">Description <span class="text-muted">(optional)</span></label>
                <input name="description" class="form-control" maxlength="255" placeholder="e.g. January 2027 intake, Saturdays 4pm" value="{{ old('description') }}">
                <div class="form-text">Class names are set by the super admin in Settings, so all churches use the same names.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Create</button></div>
        </form>
    </div>
</div>
</div>
@if(auth()->user()->role === 'ADMIN')
<div class="modal fade" id="bcSettings" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="POST" action="{{ route('bible-classes.settings') }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Bible Class settings</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label">Class names <span class="text-muted">(one per line)</span></label>
                <textarea name="class_names" class="form-control mb-1" rows="4" required>{{ old('class_names', implode("\n", $settings['class_names'])) }}</textarea>
                <div class="form-text mb-3">Churches pick one of these when they press "New class". Classes that already exist keep their names.</div>
                <label class="form-label">Foundation School lessons</label>
                @foreach($settings['lessons'] as $no => $title)
                    <div class="input-group mb-2">
                        <span class="input-group-text" style="min-width:90px;">Class {{ $no }}</span>
                        <input name="lessons[{{ $no }}]" class="form-control" required maxlength="120" value="{{ old('lessons.' . $no, $title) }}">
                    </div>
                @endforeach
                <div class="form-text">Teachers see these titles when they tick each student's progress (portal and app).</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save settings</button></div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script src="{{ asset('assets/js/select2/select2.full.min.js') }}"></script>
<script>
(function () {
    var $ = window.jQuery;
    if ($ && $.fn.select2) {
        document.querySelectorAll('.group-candidate-select').forEach(function (el) {
            var $el = $(el);
            $el.select2({
                width: '100%', placeholder: el.dataset.placeholder, dropdownParent: $el.closest('.modal'),
                ajax: { url: el.dataset.url, dataType: 'json', delay: 250, data: function (p) { return { q: p.term || '' }; }, processResults: function (d) { return d; } }
            });
        });
    }
    var reopen = @json(session('open_bible_class'));
    if (reopen && window.bootstrap) {
        var el = document.getElementById('viewBibleClassMembers' + reopen);
        if (el) new bootstrap.Modal(el).show();
    }
})();
</script>
@endpush
