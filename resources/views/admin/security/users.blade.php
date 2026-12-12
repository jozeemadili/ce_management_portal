@extends('layouts.admin.master')

@section('title', 'System Users')

@push('css')
@include('portal.programs.partials.styles')
<link rel="stylesheet" type="text/css" href="{{ asset('assets/css/select2.css') }}">
<style>
    .user-name { font-weight: 700; }
    .user-meta { font-size: .78rem; color: #6b7280; }
    .role-pill, .status-pill { display: inline-block; border-radius: 20px; padding: 2px 10px; font-size: .72rem; font-weight: 700; white-space: nowrap; }
    .role-admin { background: #e6f7ee; color: #0f9d58; }
    .role-user { background: #eef0f3; color: #4b5563; }
    .status-Active { background: #e8f1ff; color: #2e5aac; }
    .status-Inactive { background: #fde8e8; color: #b42318; }
    .must-change { background: #fff4e5; color: #b45309; }
    .users-table td, .users-table th { vertical-align: middle; }
    .users-table form { margin: 0; }
    .users-table .btn-sm { white-space: nowrap; }
    .select2-container .select2-selection--single { height: 42px; border: 1px solid #e2e6ee; border-radius: 8px; padding: 6px 4px; }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height: 40px; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>System Users</h3>
    @endslot
    @slot('breadcrumb_action_buttons')
        <li><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createLoginModal"><i class="icofont icofont-plus-circle"></i> Create login</button></li>
    @endslot
    <li class="breadcrumb-item">Security &amp; Settings</li>
    <li class="breadcrumb-item active">System Users</li>
@endcomponent

<div class="container-fluid">

@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if($message = Session::get('success'))
    <div class="alert alert-success alert-dismissible fade show">{!! $message !!}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="row mb-3">
    @foreach([
        ['Users', $stats['total'], 'bg-3', 'icofont-users-alt-4', null],
        ['Active', $stats['active'], 'bg-1', 'icofont-check-circled', 'Active'],
        ['Super admins', $stats['admins'], 'bg-6', 'icofont-crown', null],
        ['Must change password', $stats['must_change'], 'bg-4', 'icofont-key', 'must_change'],
    ] as [$label, $value, $bg, $icon, $statusFilter])
    <div class="col-xl-3 col-sm-6 mb-3 mb-xl-0">
        <a href="{{ $statusFilter ? route('portal-users', ['status' => $statusFilter]) : ($label === 'Super admins' ? route('portal-users', ['role' => 'admin']) : route('portal-users')) }}" class="text-reset">
        <div class="card prog-stat-card"><div class="stat-body">
            <div class="prog-stat-icon {{ $bg }}"><i class="icofont {{ $icon }}"></i></div>
            <div><p class="prog-stat-value">{{ $value }}</p><p class="prog-stat-label">{{ $label }}</p></div>
        </div></div>
        </a>
    </div>
    @endforeach
</div>

<div class="card prog-card">
<div class="card-body">

    <form method="GET" action="{{ route('portal-users') }}" class="prog-filter-bar row g-2 align-items-end mb-3">
        <div class="col-md-4">
            <label class="form-label">Search</label>
            <input type="text" name="q" value="{{ $q }}" class="form-control" placeholder="Name, phone (e.g. 0712345678) or email" autofocus>
        </div>
        <div class="col-md-2">
            <label class="form-label">Role</label>
            <select name="role" class="form-select">
                <option value="">Any</option>
                <option value="admin" @selected(request('role') === 'admin')>Super admin</option>
                <option value="user" @selected(request('role') === 'user')>User</option>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
                <option value="">Any</option>
                <option value="Active" @selected(request('status') === 'Active')>Active</option>
                <option value="Inactive" @selected(request('status') === 'Inactive')>Deactivated</option>
                <option value="must_change" @selected(request('status') === 'must_change')>Must change password</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button class="btn btn-primary w-100 text-nowrap"><i class="icofont icofont-search"></i> Search</button>
            @if(request()->anyFilled(['q', 'role', 'status']))
                <a href="{{ route('portal-users') }}" class="btn btn-outline-secondary" title="Clear"><i class="icofont icofont-refresh"></i></a>
            @endif
        </div>
    </form>

    @if($users->isEmpty())
        <div class="prog-empty"><i class="icofont icofont-search-user"></i>No users found{{ $q !== '' ? ' for "' . $q . '"' : '' }}.</div>
    @else
    <div class="table-responsive">
        <table class="table prog-table users-table">
            <thead>
                <tr><th>#</th><th>User</th><th>Login</th><th>Church</th><th>Role</th><th>Status</th><th class="text-end" style="min-width:300px;">Actions</th></tr>
            </thead>
            <tbody>
            @foreach($users as $user)
                @php $isAdmin = $user->role === 'ADMIN'; $locked = $isAdmin && !$iAmAdmin; @endphp
                <tr>
                    <td>{{ $users->firstItem() + $loop->index }}</td>
                    <td>
                        <div class="user-name">{{ trim($user->first_name . ' ' . $user->last_name) }}</div>
                        @if($user->must_change_password)<span class="status-pill must-change">Must change password</span>@endif
                    </td>
                    <td>
                        <div>{{ $user->mobile ? '0' . $user->mobile : '—' }}</div>
                        <div class="user-meta">{{ $user->email ?: 'no email' }}</div>
                    </td>
                    <td>{{ optional(optional($user->member)->church)->name ?? '—' }}</td>
                    <td><span class="role-pill {{ $isAdmin ? 'role-admin' : 'role-user' }}">{{ $isAdmin ? 'Super admin' : 'User' }}</span></td>
                    <td><span class="status-pill status-{{ $user->status }}">{{ $user->status === 'Inactive' ? 'Deactivated' : $user->status }}</span></td>
                    <td class="text-end">
                        <div class="d-flex gap-1 justify-content-end flex-nowrap align-items-center">
                            @menuVisible('security.access_control')
                            <a href="{{ route('access-control.index', ['user' => $user->id]) }}" class="btn btn-sm btn-light" title="Menus this user can use"><i class="icofont icofont-lock"></i> Access</a>
                            @endmenuVisible
                            @unless($locked)
                                <form method="POST" action="{{ route('portal-users-reset', $user->id) }}"
                                      onsubmit="return confirm('Reset the password of {{ addslashes(trim($user->first_name . ' ' . $user->last_name)) }} to the initial password ({{ $initialPassword }})? They will have to choose a new one when they log in, and will be logged out of the app.')">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary"><i class="icofont icofont-key"></i> Reset password</button>
                                </form>
                                @if($user->status === 'Active')
                                    @if($user->id !== Auth::id())
                                    <form method="POST" action="{{ route('portal-users-status', [$user->id, 'Inactive']) }}"
                                          onsubmit="return confirm('Deactivate {{ addslashes(trim($user->first_name . ' ' . $user->last_name)) }}? They will no longer be able to log in.')">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-danger" title="Deactivate"><i class="icofont icofont-ban"></i></button>
                                    </form>
                                    @endif
                                @else
                                    <form method="POST" action="{{ route('portal-users-status', [$user->id, 'Active']) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-success"><i class="icofont icofont-check"></i> Activate</button>
                                    </form>
                                @endif
                            @else
                                <small class="text-muted">Super admin</small>
                            @endunless
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <small class="text-muted">Showing {{ $users->firstItem() }}–{{ $users->lastItem() }} of {{ $users->total() }}</small>
        {{ $users->links() }}
    </div>
    @endif

    <p class="text-muted mt-3 mb-0" style="font-size:.82rem;">
        <strong>Reset password</strong> sets the initial password <strong>{{ $initialPassword }}</strong>; at the next login the user must choose their own.
        Members can also reset it themselves with <em>Forgot password?</em> on the login page (portal or app).
    </p>
</div>
</div>

</div>

{{-- Create a login for a member --}}
<div class="modal fade" id="createLoginModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="POST" action="{{ route('portal-users-create-login') }}">
            @csrf
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Create a login</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label">Church member</label>
                <select name="member_id" id="memberPicker" class="form-control" required></select>
                <p class="text-muted mt-2 mb-0" style="font-size:.82rem;">
                    Only members without a login are listed. They log in with their phone number and the initial password
                    <strong>{{ $initialPassword }}</strong>, then choose their own. Give them menus under Access Control.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Create login</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/select2/select2.full.min.js') }}"></script>
<script>
(function () {
    var $ = window.jQuery;
    if (!$ || !$.fn.select2) return;
    $('#memberPicker').select2({
        width: '100%',
        placeholder: 'Search a member by name or phone...',
        dropdownParent: $('#createLoginModal'),
        ajax: { url: @json(route('portal-users-members')), dataType: 'json', delay: 250, data: function (p) { return { q: p.term || '' }; }, processResults: function (d) { return d; } }
    });
})();
</script>
@endpush
