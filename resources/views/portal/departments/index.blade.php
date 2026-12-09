@extends('layouts.admin.master')

@section('title', 'Department Management')

@push('css')
<link rel="stylesheet" type="text/css" href="{{ asset('assets/css/select2.css') }}">
<style>
    .select2-container .select2-selection--single {
        height: 42px !important;
        border: 1px solid #e2e6ee !important;
        border-radius: 8px !important;
        display: flex;
        align-items: center;
        padding: 0 6px;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: normal; padding-left: 6px; }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height: 40px; }
    .select2-container--default .select2-selection--single:focus,
    .select2-container--default.select2-container--focus .select2-selection--single {
        border-color: #4d7de0 !important;
        box-shadow: 0 0 0 3px rgba(77,125,224,.15);
    }
    .select2-dropdown { border-radius: 8px; border-color: #e2e6ee; overflow: hidden; }
    .select2-search--dropdown .select2-search__field { border-radius: 6px; border: 1px solid #e2e6ee; padding: 6px 8px; }

    .dept-stat-card {
        border: none;
        border-radius: 14px;
        box-shadow: 0 2px 10px rgba(46, 90, 172, 0.08);
        overflow: hidden;
        height: 100%;
    }
    .dept-stat-card .stat-body { display: flex; align-items: center; gap: 16px; padding: 20px; }
    .dept-stat-icon {
        width: 54px; height: 54px; min-width: 54px; border-radius: 12px;
        display: flex; align-items: center; justify-content: center; font-size: 24px; color: #fff;
    }
    .dept-stat-icon.bg-total    { background: linear-gradient(135deg,#2e5aac,#4d7de0); }
    .dept-stat-icon.bg-members  { background: linear-gradient(135deg,#a855f7,#c084fc); }
    .dept-stat-icon.bg-head     { background: linear-gradient(135deg,#1fa971,#34d399); }
    .dept-stat-icon.bg-nohead   { background: linear-gradient(135deg,#e04b4b,#f0796f); }
    .dept-stat-value { font-size: 1.55rem; font-weight: 700; line-height: 1.1; margin: 0; }
    .dept-stat-label { font-size: .8rem; color: #8a92a6; margin: 0; text-transform: uppercase; letter-spacing: .04em; }

    .dept-card { border: none; border-radius: 14px; box-shadow: 0 2px 10px rgba(46,90,172,.06); }
    .dept-filter-bar { background: #f7f9fc; border-radius: 12px; padding: 16px; margin-bottom: 20px; }

    .dept-table thead th {
        background: #f0f3f9; border-bottom: none; font-size: .78rem;
        text-transform: uppercase; letter-spacing: .03em; color: #6b7280; white-space: nowrap;
    }
    .dept-table tbody tr { transition: background .15s ease; }
    .dept-table tbody tr:hover { background: #f7f9fc; }
    .dept-table td { vertical-align: middle; }

    .dept-name-cell { display: flex; align-items: center; gap: 10px; }
    .dept-avatar {
        width: 38px; height: 38px; min-width: 38px; border-radius: 10px;
        background: linear-gradient(135deg,#2e5aac,#4d7de0); color: #fff;
        display: flex; align-items: center; justify-content: center; font-size: 16px;
    }
    .badge-members-pill { background:#f3e8ff; color:#7e22ce; font-weight:600; padding:4px 10px; border-radius:20px; font-size:.72rem; }
    .badge-head-pill { background:#e6f7ee; color:#0f9d58; font-weight:600; padding:4px 10px; border-radius:20px; font-size:.72rem; }
    .badge-unassigned { background:#fff4e5; color:#b45309; font-weight:600; padding:4px 10px; border-radius:20px; font-size:.72rem; }
    .badge-designation-pill { background: #eef2ff; color: #4338ca; font-weight: 600; font-size: .68rem; padding: 4px 9px; border-radius: 20px; display: inline-block; margin: 1px 2px 1px 0; }

    .dept-empty { padding: 60px 20px; text-align: center; color: #9aa2b1; }
    .dept-empty i { font-size: 48px; display: block; margin-bottom: 12px; color: #c8cedb; }

    /* ---- modal polish ---- */
    .modal-content { border: none; border-radius: 16px; overflow: hidden; }
    .modal-header { border-bottom: none; padding: 18px 24px; }
    .modal-header .modal-title { font-weight: 600; }
    .modal-body { padding: 22px 24px; }
    .modal-body label.form-label { font-weight: 600; font-size: .82rem; color: #4b5563; }
    .modal-body .form-control, .modal-body .form-select { border-radius: 8px; border: 1px solid #e2e6ee; }
    .modal-body .form-control:focus, .modal-body .form-select:focus { border-color: #4d7de0; box-shadow: 0 0 0 3px rgba(77,125,224,.15); }
    .modal-footer { border-top: 1px solid #f0f2f7; padding: 16px 24px; }
    .modal-section-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: #9aa2b1; font-weight: 700; margin: 4px 0 10px; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Department Management</h3>
    @endslot

    @slot('breadcrumb_action_buttons')
        <li>
            <a class="btn btn-outline-success" href="{{ route('departments-export', request()->query()) }}">
                Export Excel <i class="icofont icofont-file-excel"></i>
            </a>
        </li>
        <li>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newDepartmentModal">
                New Department <i class="icofont icofont-plus-circle"></i>
            </button>
        </li>
    @endslot

    <li class="breadcrumb-item">Church</li>
    <li class="breadcrumb-item active">Departments</li>
@endcomponent

<div class="container-fluid">

{{-- ERRORS --}}
@if ($errors->any())
    @foreach ($errors->all() as $error)
        <div class="alert alert-danger alert-dismissible fade show">
            {{ $error }}
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endforeach
@endif

{{-- SUCCESS --}}
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">
        {{ session('success') }}
        <button class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

{{-- ================= STAT CARDS ================= --}}
<div class="row mb-3">
    <div class="col-xl-3 col-sm-6 mb-3 mb-xl-0">
        <div class="card dept-stat-card">
            <div class="stat-body">
                <div class="dept-stat-icon bg-total"><i class="icofont icofont-briefcase"></i></div>
                <div>
                    <p class="dept-stat-value">{{ $stats['total'] }}</p>
                    <p class="dept-stat-label">Total Departments</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-sm-6 mb-3 mb-xl-0">
        <div class="card dept-stat-card">
            <div class="stat-body">
                <div class="dept-stat-icon bg-members"><i class="icofont icofont-people"></i></div>
                <div>
                    <p class="dept-stat-value">{{ $stats['members'] }}</p>
                    <p class="dept-stat-label">Members in Departments</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-sm-6 mb-3 mb-xl-0">
        <div class="card dept-stat-card">
            <div class="stat-body">
                <div class="dept-stat-icon bg-head"><i class="icofont icofont-crown"></i></div>
                <div>
                    <p class="dept-stat-value">{{ $stats['with_head'] }}</p>
                    <p class="dept-stat-label">With Head</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-sm-6">
        <div class="card dept-stat-card">
            <div class="stat-body">
                <div class="dept-stat-icon bg-nohead"><i class="icofont icofont-warning"></i></div>
                <div>
                    <p class="dept-stat-value">{{ $stats['without_head'] }}</p>
                    <p class="dept-stat-label">Without Head</p>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
<div class="col-sm-12">
<div class="card dept-card">
<div class="card-body">

{{-- ================= FILTER BAR ================= --}}
<form method="GET" action="{{ route('department.management') }}" class="dept-filter-bar">
<div class="row g-2 align-items-end">
    <div class="col-md-5">
        <label class="form-label mb-1">Search</label>
        <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search by department name">
    </div>
    <div class="col-md-5">
        <label class="form-label mb-1">Church</label>
        <select name="church_id" class="form-control dept-church-select">
            <option value="">All Churches</option>
            @foreach($churches as $church)
                <option value="{{ $church->id }}" @selected(request('church_id') == $church->id)>{{ strtoupper($church->name) }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2 d-flex gap-2">
        <button class="btn btn-primary w-100" type="submit"><i class="icofont icofont-search"></i> Filter</button>
        @if(request()->anyFilled(['q','church_id']))
        <a href="{{ route('department.management') }}" class="btn btn-outline-secondary" title="Clear filters"><i class="icofont icofont-refresh"></i></a>
        @endif
    </div>
</div>
</form>

{{-- DEPARTMENTS TABLE --}}
@if($departments->count())
<div class="table-responsive">
<table class="table dept-table align-middle">
<thead>
<tr>
    <th>#</th>
    <th>Department</th>
    <th>Church</th>
    <th>Members</th>
    <th>Department Head</th>
    <th class="text-end">Actions</th>
</tr>
</thead>
<tbody>
@foreach($departments as $department)
@php($head = $department->members->first(fn($m) => $m->pivot->role === 'DEPARTMENT_HEAD'))
<tr>
    <td>{{ $loop->iteration + ($departments->currentPage() - 1) * $departments->perPage() }}</td>
    <td>
        <div class="dept-name-cell">
            <div class="dept-avatar"><i class="icofont icofont-briefcase"></i></div>
            <div>
                <span class="fw-semibold d-block">{{ strtoupper($department->name) }}</span>
                @if($department->description)
                    <small class="text-muted">{{ \Illuminate\Support\Str::limit($department->description, 40) }}</small>
                @endif
            </div>
        </div>
    </td>
    <td>{{ $department->church->name ?? 'N/A' }}</td>
    <td><span class="badge-members-pill">{{ $department->members->where('member_type', '!=', 'new_soul')->count() }}</span>
        @if($soulCount = $department->members->where('member_type', 'new_soul')->count())<small class="text-muted d-block">+ {{ $soulCount }} new soul{{ $soulCount === 1 ? '' : 's' }}</small>@endif</td>
    <td>
        @if($head)
            {{ $head->first_name }} {{ $head->last_name }}
        @else
            <span class="badge-unassigned">Not Assigned</span>
        @endif
    </td>
    <td class="text-end">
        <button class="btn btn-sm btn-light"
            data-bs-toggle="modal"
            data-bs-target="#viewDepartmentMembers{{ $department->id }}" title="Manage">
            <i class="icofont icofont-users"></i> Manage
        </button>
    </td>
</tr>
@endforeach
</tbody>
</table>

<div class="d-flex justify-content-end">
    {{ $departments->links() }}
</div>
</div>
@else
<div class="dept-empty">
    <i class="icofont icofont-briefcase"></i>
    <p class="mb-0">No departments found @if(request()->anyFilled(['q','church_id'])) for the selected filters @endif.</p>
</div>
@endif

</div>
</div>
</div>
</div>

</div>

{{-- ================= VIEW DEPARTMENT MEMBERS MODAL ================= --}}
@foreach($departments as $department)
    @include('portal.partials.group-manage-modal', ['kind' => 'department', 'group' => $department, 'prefix' => 'departments', 'modalId' => 'viewDepartmentMembers' . $department->id, 'siblings' => $siblingsByChurch->get($department->church_id, collect())])
@endforeach

{{-- ================= NEW DEPARTMENT MODAL ================= --}}
<div class="modal fade" id="newDepartmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="icofont icofont-plus-circle"></i> Create Department</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                @if(Auth::user()->member)
                @livewire('department.create-department')
                @else
                <div class="alert alert-info mb-0">Your account is not linked to a church member, so it can't create one here. Ask the pastor or an admin of that church.</div>
                @endif
            </div>

        </div>
    </div>
</div>

@endsection

@push('scripts')
<script src="{{ asset('assets/js/select2/select2.full.min.js') }}"></script>
<script>
    /* --------------------------------
     | SEARCHABLE PICKERS (Select2)
     |---------------------------------*/
    (function () {
        var $ = window.jQuery;
        if (!$ || !$.fn.select2) return;

        function initSelect2In(root, selector, opts) {
            var $scope = root ? $(root) : $(document);
            $scope.find(selector).each(function () {
                var $el = $(this);
                if ($el.hasClass('select2-hidden-accessible')) {
                    $el.select2('destroy');
                }
                var $modal = $el.closest('.modal');
                $el.select2(Object.assign({
                    allowClear: true,
                    width: '100%',
                    dropdownParent: $modal.length ? $modal : undefined
                }, opts || {}));
            });
        }

        // Church filter on the main listing (plain page select, init once).
        // Note: deliberately NOT applied inside the New Department modal - that
        // form is a Livewire component whose member rows re-render on every
        // add/remove/validation round-trip. Select2 wraps a <select> with extra
        // DOM Livewire doesn't know about, and Livewire's morphdom diff against
        // that untracked markup can break the component's click handlers
        // entirely (e.g. "Add Member" appearing to do nothing).
        initSelect2In(document, '.dept-church-select', { placeholder: 'Search for a church...' });
    })();
</script>
<script>
/* Manage popup: searchable "Add a person" picker; reopen the popup after an action. */
(function () {
    var $ = window.jQuery;
    if ($ && $.fn.select2) {
        document.querySelectorAll('.group-candidate-select').forEach(function (el) {
            var $el = $(el);
            $el.select2({
                width: '100%',
                placeholder: el.dataset.placeholder,
                dropdownParent: $el.closest('.modal'),
                ajax: { url: el.dataset.url, dataType: 'json', delay: 250, data: function (p) { return { q: p.term || '' }; }, processResults: function (d) { return d; } }
            });
        });
    }
    var reopen = @json(session('open_department'));
    if (reopen && window.bootstrap) {
        var el = document.getElementById('viewDepartmentMembers' + reopen);
        if (el) new bootstrap.Modal(el).show();
    }
})();
</script>
@endpush
