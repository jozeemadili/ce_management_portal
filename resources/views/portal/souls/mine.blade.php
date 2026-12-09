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
    <li class="breadcrumb-item">Summary</li>
    <li class="breadcrumb-item active">My Souls</li>
@endcomponent

<div class="container-fluid">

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
@endif

</div>
@endsection

@if($member)
@push('scripts')
@include('portal.partials.chartjs')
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
