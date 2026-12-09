@extends('layouts.admin.master')

@section('title', 'New Souls Dashboard')

@push('css')
@include('portal.programs.partials.styles')
<style>
    .funnel-row { display: flex; align-items: center; gap: 12px; padding: 10px 0; border-bottom: 1px solid #f0f2f7; }
    .funnel-row:last-child { border-bottom: none; }
    .funnel-label { width: 160px; font-size: .82rem; color: #4b5563; font-weight: 600; }
    .funnel-bar-wrap { flex: 1; }
    .funnel-count { width: 40px; text-align: right; font-weight: 700; font-size: .9rem; }
    .mini-list-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #f0f2f7; font-size: .84rem; }
    .mini-list-row:last-child { border-bottom: none; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>New Souls Dashboard</h3>
    @endslot
    @slot('breadcrumb_action_buttons')
        <li>
            <a class="btn btn-outline-primary" href="{{ $churchView ? route('invitees.index') : route('new-souls.index') }}">
                <i class="icofont icofont-listing-box"></i> {{ $churchView ? 'New Invitees List' : 'New Souls List' }}
            </a>
        </li>
    @endslot
    @if($churchView)
        <li class="breadcrumb-item">Church Setup</li>
        <li class="breadcrumb-item active">New Souls Dashboard</li>
    @else
        <li class="breadcrumb-item"><a href="{{ route('new-souls.index') }}">New Souls</a></li>
        <li class="breadcrumb-item active">Dashboard</li>
    @endif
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

<form method="GET" class="prog-filter-bar row g-2 align-items-end">
    <div class="col-md-4">
        <label class="form-label">Church</label>
        <select name="church" class="form-select" onchange="this.form.submit()">
            <option value="">All my churches</option>
            @foreach($churches as $c)
                <option value="{{ $c->id }}" @selected($selectedChurch && $selectedChurch->id === $c->id)>{{ strtoupper($c->name) }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label">Period (when won)</label>
        <select name="period" class="form-select" id="soulPeriod" onchange="document.getElementById('soulCustom').classList.toggle('d-none', this.value !== 'custom'); if (this.value !== 'custom') this.form.submit()">
            @foreach(['all' => 'All time', 'today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'year' => 'This year', 'custom' => 'Choose dates...'] as $k => $l)
                <option value="{{ $k }}" @selected($period === $k)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-5 {{ $period === 'custom' ? '' : 'd-none' }}" id="soulCustom">
        <div class="row g-2">
            <div class="col-5"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $from }}"></div>
            <div class="col-5"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $to }}"></div>
            <div class="col-2 d-flex align-items-end"><button class="btn btn-primary w-100"><i class="icofont icofont-search"></i></button></div>
        </div>
    </div>
</form>

<p class="text-muted mb-2" style="font-size:.85rem;">
    <strong>{{ $periodLabel }}</strong> &middot; {{ $selectedChurch ? strtoupper($selectedChurch->name) : 'all your churches' }}.
    <strong>Won</strong> = new souls recorded; <strong>Saved</strong> = of them, became full members; <strong>Pending</strong> = still being followed up.
</p>

<div class="row mb-3">
    @foreach([
        ['Souls Won', $souls['won'], 'bg-3', 'icofont-heart-alt', 'Recorded as new souls'],
        ['Souls Saved', $souls['saved'], 'bg-1', 'icofont-check-circled', 'Became full members'],
        ['Souls Pending', $souls['pending'], 'bg-4', 'icofont-clock-time', 'Still in follow-up' . ($souls['closed'] ? ' · ' . $souls['closed'] . ' closed' : '')],
        ['Saved Rate', $souls['saved_rate'] . '%', 'bg-6', 'icofont-chart-line', 'Saved out of won'],
    ] as [$label, $value, $bg, $icon, $hint])
    <div class="col-xl-3 col-sm-6 mb-3 mb-xl-0">
        <div class="card prog-stat-card">
            <div class="stat-body">
                <div class="prog-stat-icon {{ $bg }}"><i class="icofont {{ $icon }}"></i></div>
                <div><p class="prog-stat-value">{{ $value }}</p><p class="prog-stat-label">{{ $label }}</p><small class="text-muted" style="font-size:.72rem;">{{ $hint }}</small></div>
            </div>
        </div>
    </div>
    @endforeach
</div>

<div class="row">
    <div class="col-lg-7 mb-3">
        <div class="card prog-card h-100">
            <div class="card-body">
                <p class="modal-section-label">Souls won and saved - last 6 months
                    <span class="float-end" style="font-weight:600;text-transform:none;">
                        <span style="display:inline-block;width:10px;height:10px;background:#7c5cd1;border-radius:2px;"></span> Won
                        <span style="display:inline-block;width:10px;height:10px;background:#1fa971;border-radius:2px;margin-left:10px;"></span> Saved
                    </span>
                </p>
                <div style="height:240px;"><canvas id="soulsTrend"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-5 mb-3">
        <div class="card prog-card h-100">
            <div class="card-body">
                <p class="modal-section-label">Top soul winners ({{ $periodLabel }})</p>
                @forelse($winners as $i => $w)
                    <div class="funnel-row">
                        <div class="funnel-label" style="width:auto;flex:1;">
                            {{ $i + 1 }}. {{ optional($w->invitedByMember)->first_name }} {{ optional($w->invitedByMember)->last_name }}
                            <div class="text-muted" style="font-weight:400;font-size:.75rem;">{{ optional(optional($w->invitedByMember)->church)->name }}</div>
                        </div>
                        <div class="text-end" style="font-size:.82rem;"><strong>{{ $w->won }}</strong> won<br><span class="text-muted">{{ $w->saved }} saved</span></div>
                    </div>
                @empty
                    <div class="text-muted" style="font-size:.85rem;">No souls brought by members in this period yet. A soul counts for a member when they check in with the people they came with.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

<div class="card prog-card mb-3">
    <div class="card-body">
        <p class="modal-section-label">By church ({{ $periodLabel }})</p>
        @if($soulsByChurch->isEmpty())
            <div class="text-muted" style="font-size:.85rem;">No souls in this period.</div>
        @else
        <div class="table-responsive">
            <table class="table prog-table mb-0">
                <thead><tr><th>Church</th><th class="text-end">Won</th><th class="text-end">Saved</th><th class="text-end">Pending</th><th style="width:30%;">Saved rate</th></tr></thead>
                <tbody>
                @foreach($soulsByChurch as $row)
                    @php $rate = $row->won ? round($row->saved * 100 / $row->won) : 0; @endphp
                    <tr>
                        <td>{{ optional($row->church)->name ?? '—' }}</td>
                        <td class="text-end"><strong>{{ $row->won }}</strong></td>
                        <td class="text-end">{{ $row->saved }}</td>
                        <td class="text-end">{{ $row->pending }}</td>
                        <td><div class="d-flex align-items-center gap-2"><div class="prog-progress flex-grow-1"><div class="prog-progress-bar" style="width: {{ $rate }}%"></div></div><small>{{ $rate }}%</small></div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>

<div class="row">
    <div class="col-lg-6 mb-3">
        <div class="card prog-card h-100">
            <div class="card-body">
                <p class="modal-section-label">Follow-Up Funnel</p>
                @php $maxFunnel = max(array_merge(array_values($funnel), [1])); @endphp
                @foreach(['new'=>'New','contacted'=>'Contacted','follow_up'=>'Follow-Up In Progress','foundation_classes'=>'Foundation Classes','connected_to_cell'=>'Connected to Cell','became_member'=>'Became Member','closed'=>'Closed'] as $key => $label)
                <div class="funnel-row">
                    <div class="funnel-label">{{ $label }}</div>
                    <div class="funnel-bar-wrap">
                        <div class="prog-progress"><div class="prog-progress-bar" style="width: {{ $funnel[$key] > 0 ? max(4, round($funnel[$key]/$maxFunnel*100)) : 0 }}%"></div></div>
                    </div>
                    <div class="funnel-count">{{ $funnel[$key] }}</div>
                </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="col-lg-6 mb-3">
        <div class="card prog-card h-100">
            <div class="card-body">
                <p class="modal-section-label">By Program</p>
                @forelse($byProgram as $row)
                <div class="mini-list-row">
                    <span>{{ optional($row->firstVisitProgram)->name ?? 'Unknown' }}</span>
                    <strong>{{ $row->total }}</strong>
                </div>
                @empty
                <p class="text-muted mb-0">No data yet.</p>
                @endforelse
            </div>
        </div>
    </div>

</div>

<div class="card prog-card mt-1">
<div class="card-body">
    <p class="modal-section-label">Follow-up worklist ({{ $worklist->count() }})</p>
    <p class="text-muted" style="font-size:.85rem;">New souls still being followed up, longest waiting first. Update their status as you go; choose <strong>Became Member</strong> when they join (they get a login).</p>
    @if($worklist->isEmpty())
        <div class="prog-empty py-3"><i class="icofont icofont-check-circled"></i>Everyone is followed up. 🎉</div>
    @else
    <div class="table-responsive">
    <table class="table prog-table">
        <thead><tr><th>New soul</th><th>First visit</th><th>Follow-up status</th><th>Church (assign)</th></tr></thead>
        <tbody>
        @foreach($worklist as $v)
            <tr>
                <td>
                    <strong>{{ trim($v->first_name . ' ' . $v->last_name) }}</strong>
                    <div class="text-muted" style="font-size:.75rem;">{{ $v->phone ?: '—' }}@if($v->location) &middot; {{ $v->location }}@endif</div>
                </td>
                <td>{{ optional($v->first_visit_date)->format('d M Y') }}<div class="text-muted" style="font-size:.75rem;">{{ optional($v->first_visit_date)->diffForHumans() }} &middot; {{ optional($v->firstVisitProgram)->name }}</div></td>
                <td>
                    <form method="POST" action="{{ route('new-souls.status', $v->id) }}" class="d-flex gap-1 flex-wrap"
                          onsubmit="return this.status.value !== 'became_member' || confirm('Make {{ addslashes($v->first_name) }} a member?')">
                        @csrf
                        <select name="status" class="form-select form-select-sm" style="max-width:190px;">
                            @foreach(['new'=>'New','contacted'=>'Contacted','follow_up'=>'Follow-Up In Progress','foundation_classes'=>'Foundation Classes','connected_to_cell'=>'Connected to Cell','became_member'=>'Became Member','closed'=>'Closed'] as $val => $label)
                                <option value="{{ $val }}" @selected($v->follow_up_status === $val)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <input name="notes" class="form-control form-control-sm" style="max-width:170px;" placeholder="Note (optional)">
                        <button class="btn btn-sm btn-primary">Save</button>
                    </form>
                </td>
                <td>@include('portal.churches.invitees.partials.assign', ['invitee' => $v, 'occurrence' => null])</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
</div>

</div>

@endsection

@push('scripts')
@include('portal.partials.chartjs')
<script>
(function () {
    var el = document.getElementById('soulsTrend');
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
