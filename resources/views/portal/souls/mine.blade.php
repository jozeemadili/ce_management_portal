@extends('layouts.admin.master')

@section('title', 'My Souls')

@push('css')
@include('portal.programs.partials.styles')
<style>
    .rank-badge { display: inline-flex; align-items: center; gap: 6px; background: #fff4e5; color: #b45309; border-radius: 20px; padding: 4px 12px; font-weight: 700; font-size: .85rem; }
    .soul-status { display: inline-block; border-radius: 20px; padding: 2px 9px; font-size: .72rem; font-weight: 700; background: #eef0f3; color: #4b5563; }
    .soul-status.saved { background: #e6f7ee; color: #0f9d58; }
    .soul-status.closed { background: #fde8e8; color: #b42318; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>My Souls</h3>
    @endslot
    @slot('breadcrumb_action_buttons')
        @if($member)
        <li><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#recordSoulsModal"><i class="icofont icofont-plus-circle"></i> Record souls I won</button></li>
        @endif
    @endslot
    <li class="breadcrumb-item">Souls</li>
    <li class="breadcrumb-item active">My Souls</li>
@endcomponent

<div class="container-fluid">

@if ($errors->any())
    @foreach ($errors->all() as $error)
        <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
    @endforeach
@endif
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif
@if(session('skipped'))
    <div class="alert alert-warning alert-dismissible fade show">
        <strong>Not recorded:</strong>
        <ul class="mb-0">@foreach(session('skipped') as $line)<li>{{ $line }}</li>@endforeach</ul>
        <button class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

@if(!$member)
    <div class="card prog-card"><div class="card-body prog-empty"><i class="icofont icofont-heart-alt"></i>Your account is not linked to a church member, so there are no souls to show.</div></div>
@else

<form method="GET" class="prog-filter-bar row g-2 align-items-end">
    <div class="col-md-3">
        <label class="form-label">Period (when won)</label>
        <select name="period" class="form-select" onchange="document.getElementById('mineCustom').classList.toggle('d-none', this.value !== 'custom'); if (this.value !== 'custom') this.form.submit()">
            @foreach(['all' => 'All time', 'today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'year' => 'This year', 'custom' => 'Choose dates...'] as $k => $l)
                <option value="{{ $k }}" @selected($period === $k)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-5 {{ $period === 'custom' ? '' : 'd-none' }}" id="mineCustom">
        <div class="row g-2">
            <div class="col-5"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $from }}"></div>
            <div class="col-5"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $to }}"></div>
            <div class="col-2 d-flex align-items-end"><button class="btn btn-primary w-100"><i class="icofont icofont-search"></i></button></div>
        </div>
    </div>
    <div class="col-md-4 text-md-end">
        @if($rank['rank'])
            <span class="rank-badge"><i class="icofont icofont-trophy"></i> #{{ $rank['rank'] }} of {{ $rank['of'] }} soul winners in {{ optional($member->church)->name }} this year</span>
        @else
            <span class="text-muted" style="font-size:.85rem;">Win your first soul this year to appear among your church's soul winners.</span>
        @endif
    </div>
</form>

<p class="text-muted mb-2" style="font-size:.85rem;">
    <strong>{{ $periodLabel }}</strong>. Souls you brought to a service, invited, or registered for an event.
    <strong>Saved</strong> = became full members; <strong>Pending</strong> = still being followed up.
    All time: {{ $allTime['won'] }} won, {{ $allTime['saved'] }} saved.
</p>

<div class="row mb-3">
    @foreach([
        ['Souls I Won', $summary['won'], 'bg-3', 'icofont-heart-alt'],
        ['Saved', $summary['saved'], 'bg-1', 'icofont-check-circled'],
        ['Pending', $summary['pending'], 'bg-4', 'icofont-clock-time'],
        ['Saved Rate', $summary['saved_rate'] . '%', 'bg-6', 'icofont-chart-line'],
    ] as [$label, $value, $bg, $icon])
    <div class="col-xl-3 col-sm-6 mb-3 mb-xl-0">
        <div class="card prog-stat-card"><div class="stat-body">
            <div class="prog-stat-icon {{ $bg }}"><i class="icofont {{ $icon }}"></i></div>
            <div><p class="prog-stat-value">{{ $value }}</p><p class="prog-stat-label">{{ $label }}</p></div>
        </div></div>
    </div>
    @endforeach
</div>

<div class="row">
    <div class="col-lg-5 mb-3">
        <div class="card prog-card h-100">
            <div class="card-body">
                <p class="modal-section-label">My souls - last 6 months
                    <span class="float-end" style="font-weight:600;text-transform:none;">
                        <span style="display:inline-block;width:10px;height:10px;background:#7c5cd1;border-radius:2px;"></span> Won
                        <span style="display:inline-block;width:10px;height:10px;background:#1fa971;border-radius:2px;margin-left:10px;"></span> Saved
                    </span>
                </p>
                <div style="height:230px;"><canvas id="mySoulsTrend"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-7 mb-3">
        <div class="card prog-card h-100">
            <div class="card-body">
                <p class="modal-section-label">My souls ({{ $souls->count() }})</p>
                @if($souls->isEmpty())
                    <div class="prog-empty py-3"><i class="icofont icofont-heart-alt"></i>No souls in this period yet. When you bring someone to a service, check in and add the people you came with - they count here.</div>
                @else
                <div class="table-responsive" style="max-height:420px;">
                    <table class="table prog-table mb-0">
                        <thead><tr><th>Soul</th><th>Won</th><th>Progress</th></tr></thead>
                        <tbody>
                        @foreach($souls as $s)
                            <tr>
                                <td><strong>{{ $s['name'] }}</strong><div class="text-muted" style="font-size:.75rem;">{{ $s['phone'] ?: '' }}{{ $s['church'] ? ' · ' . $s['church'] : '' }}</div></td>
                                <td style="white-space:nowrap;">{{ $s['won_on'] ? \Illuminate\Support\Carbon::parse($s['won_on'])->format('d M Y') : '—' }}</td>
                                <td>
                                    <span class="soul-status {{ $s['saved'] ? 'saved' : ($s['status'] === 'closed' ? 'closed' : '') }}">{{ $s['status_label'] }}</span>
                                    <div class="text-muted" style="font-size:.75rem;">Foundation {{ $s['foundation_done'] }}/{{ $s['foundation_total'] }}{{ $s['cell'] ? ' · Cell: ' . strtoupper($s['cell']) : '' }}</div>
                                    <div style="font-size:.75rem;">
                                        @if($s['came_to_church'])
                                            <span class="text-success"><i class="icofont icofont-check-circled"></i> Came to church {{ \Illuminate\Support\Carbon::parse($s['first_visit'])->format('d M Y') }}</span>
                                        @else
                                            <span class="text-warning"><i class="icofont icofont-clock-time"></i> Not yet in church - invite them this Sunday</span>
                                        @endif
                                        @if($s['source'] === 'evangelism')<span class="text-muted"> · evangelism</span>@endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

@if($mapPoints->isNotEmpty())
<div class="card prog-card mb-3"><div class="card-body p-2">
    <p class="modal-section-label px-2 pt-2">Where I won souls ({{ $mapPoints->count() }})</p>
    @include('portal.partials.souls-map', ['mapId' => 'mySoulsMap', 'points' => $mapPoints, 'height' => 380])
</div></div>
@endif

{{-- Record souls I won (evangelism) --}}
<div class="modal fade" id="recordSoulsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="{{ route('my-souls.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="icofont icofont-heart-alt"></i> Record souls I won</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted" style="font-size:.85rem;">
                    People you reached through evangelism. They are recorded as new souls of {{ optional($member->church)->name }}, won by you.
                    When they come to church and check in with their phone number, everyone sees they were won by you - and the follow-up team can put them in your cell.
                </p>
                <div class="row g-2 mb-3">
                    <div class="col-md-3"><label class="form-label">Date won</label><input type="date" name="won_on" class="form-control" value="{{ old('won_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></div>
                    <div class="col-md-9">
                        <label class="form-label">Where you won them (for the Souls Map)</label>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <button type="button" class="btn btn-outline-primary" id="useLocation"><i class="icofont icofont-location-pin"></i> Use my current location</button>
                            <span id="locationStatus" class="text-muted" style="font-size:.85rem;">Optional. Best done on the spot, on a phone.</span>
                        </div>
                        <input type="hidden" name="lat" id="locLat" value="{{ old('lat') }}">
                        <input type="hidden" name="lng" id="locLng" value="{{ old('lng') }}">
                        <input type="hidden" name="accuracy" id="locAcc" value="{{ old('accuracy') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Photo / selfie with them (optional)</label>
                        <input type="file" name="photo" class="form-control" accept="image/*">
                        <small class="text-muted">Shows on the Souls Map when someone clicks the place.</small>
                    </div>
                </div>
                <div id="soulRows">
                    @foreach(old('people', [[]]) as $i => $p)
                    <div class="row g-2 mb-2 soul-row">
                        <div class="col-md-3"><input class="form-control" name="people[{{ $i }}][first_name]" value="{{ $p['first_name'] ?? '' }}" placeholder="First name *"></div>
                        <div class="col-md-2"><input class="form-control" name="people[{{ $i }}][last_name]" value="{{ $p['last_name'] ?? '' }}" placeholder="Last name"></div>
                        <div class="col-md-2"><input class="form-control" name="people[{{ $i }}][phone]" value="{{ $p['phone'] ?? '' }}" placeholder="Phone e.g. 0712345678"></div>
                        <div class="col-md-3"><input class="form-control" name="people[{{ $i }}][location]" value="{{ $p['location'] ?? '' }}" placeholder="Where they live (area)"></div>
                        <div class="col-md-1">
                            <select class="form-select" name="people[{{ $i }}][gender]">
                                <option value="">-</option>
                                <option value="male" @selected(($p['gender'] ?? '') === 'male')>M</option>
                                <option value="female" @selected(($p['gender'] ?? '') === 'female')>F</option>
                            </select>
                        </div>
                        <div class="col-md-1"><button type="button" class="btn btn-light w-100 remove-row" title="Remove"><i class="icofont icofont-close"></i></button></div>
                    </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm" id="addSoulRow"><i class="icofont icofont-plus"></i> Add another person</button>
                <p class="text-muted mt-2 mb-0" style="font-size:.78rem;">A phone number is the best way for the church to recognise them when they come. Someone whose number is already in the system is not recorded twice.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary"><i class="icofont icofont-save"></i> Save souls</button>
            </div>
        </form>
    </div>
</div>
@endif

</div>
@endsection

@if($member)
@push('scripts')
@include('portal.partials.chartjs')
<script>
(function () {
    var rows = document.getElementById('soulRows');
    var next = rows.querySelectorAll('.soul-row').length;
    document.getElementById('addSoulRow').addEventListener('click', function () {
        var tpl = rows.querySelector('.soul-row').cloneNode(true);
        tpl.querySelectorAll('input, select').forEach(function (el) {
            el.name = el.name.replace(/people\[\d+\]/, 'people[' + next + ']');
            el.value = '';
        });
        next++;
        rows.appendChild(tpl);
        tpl.querySelector('input').focus();
    });
    rows.addEventListener('click', function (e) {
        var btn = e.target.closest('.remove-row');
        if (!btn) return;
        if (rows.querySelectorAll('.soul-row').length > 1) btn.closest('.soul-row').remove();
        else btn.closest('.soul-row').querySelectorAll('input').forEach(function (i) { i.value = ''; });
    });
    var status = document.getElementById('locationStatus');
    document.getElementById('useLocation').addEventListener('click', function () {
        if (!navigator.geolocation) { status.textContent = 'This browser cannot share its location.'; return; }
        status.textContent = 'Finding your location...';
        navigator.geolocation.getCurrentPosition(function (pos) {
            document.getElementById('locLat').value = pos.coords.latitude.toFixed(7);
            document.getElementById('locLng').value = pos.coords.longitude.toFixed(7);
            document.getElementById('locAcc').value = Math.round(pos.coords.accuracy);
            status.innerHTML = '<span class="text-success"><i class="icofont icofont-check-circled"></i> Location captured (±' + Math.round(pos.coords.accuracy) + ' m)</span>';
        }, function (err) {
            status.textContent = err.code === 1 ? 'Location permission was refused - you can still save without it.' : 'Could not get the location - you can still save without it.';
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    });
    if (@json(request()->boolean('record') || $errors->any()) && window.bootstrap) {
        new bootstrap.Modal(document.getElementById('recordSoulsModal')).show();
    }
})();
</script>
<script>
(function () {
    var el = document.getElementById('mySoulsTrend');
    if (!el || !window.Chart) return;
    var data = @json($trend);
    new Chart(el, {
        type: 'bar',
        data: {
            labels: data.map(function (d) { return d.label; }),
            datasets: [
                { label: 'Won', data: data.map(function (d) { return d.won; }), backgroundColor: '#7c5cd1' },
                { label: 'Saved', data: data.map(function (d) { return d.saved; }), backgroundColor: '#1fa971' }
            ]
        },
        options: { maintainAspectRatio: false, responsive: true, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
})();
</script>
@endpush
@endif
