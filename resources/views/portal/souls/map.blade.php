@extends('layouts.admin.master')

@section('title', 'Souls Map')

@push('css')
@include('portal.programs.partials.styles')
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Souls Map</h3>
    @endslot
    <li class="breadcrumb-item">Summary</li>
    <li class="breadcrumb-item active">Souls Map</li>
@endcomponent

<div class="container-fluid">

<form method="GET" class="prog-filter-bar row g-2 align-items-end">
    <div class="col-md-4">
        <label class="form-label">Church</label>
        <select name="church" class="form-select" onchange="this.form.submit()">
            <option value="">All my churches</option>
            @foreach($churches as $c)
                <option value="{{ $c->id }}" @selected($selected && $selected->id === $c->id)>{{ strtoupper($c->name) }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label">Period (when won)</label>
        <select name="period" class="form-select" onchange="document.getElementById('mapCustom').classList.toggle('d-none', this.value !== 'custom'); if (this.value !== 'custom') this.form.submit()">
            @foreach(['all' => 'All time', 'today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'year' => 'This year', 'custom' => 'Choose dates...'] as $k => $l)
                <option value="{{ $k }}" @selected($period === $k)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-5 {{ $period === 'custom' ? '' : 'd-none' }}" id="mapCustom">
        <div class="row g-2">
            <div class="col-5"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="{{ $from }}"></div>
            <div class="col-5"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="{{ $to }}"></div>
            <div class="col-2 d-flex align-items-end"><button class="btn btn-primary w-100"><i class="icofont icofont-search"></i></button></div>
        </div>
    </div>
</form>

<p class="text-muted mb-2" style="font-size:.85rem;">
    <strong>{{ $periodLabel }}</strong> &middot; {{ $selected ? strtoupper($selected->name) : 'all your churches' }}.
    <strong>{{ $points->count() }}</strong> of {{ $total }} souls won have a location (captured when souls are recorded with the app or the "Use my location" button).
    The redder the area, the more souls were won there.
</p>

<div class="row">
    <div class="col-xl-8 mb-3">
        <div class="card prog-card h-100"><div class="card-body p-2">
            @include('portal.partials.souls-map', ['mapId' => 'soulsMap', 'points' => $points, 'height' => 560])
        </div></div>
    </div>
    <div class="col-xl-4 mb-3">
        <div class="card prog-card h-100"><div class="card-body">
            <p class="modal-section-label">Most impacted places</p>
            @forelse($hotspots as $i => $h)
                <div class="d-flex justify-content-between align-items-center py-2" style="border-bottom:1px solid #f0f2f7; cursor:pointer;"
                     onclick="window.soulsMapMap && window.soulsMapMap.setView([{{ $h['lat'] }}, {{ $h['lng'] }}], 15)" title="Show on the map">
                    <div>
                        <strong>{{ $i + 1 }}. {{ $h['area'] }}</strong>
                        <div class="text-muted" style="font-size:.75rem;">{{ $h['winners'] }} soul winner{{ $h['winners'] === 1 ? '' : 's' }} &middot; {{ $h['saved'] }} saved</div>
                    </div>
                    <span class="badge bg-primary" style="font-size:.85rem;">{{ $h['won'] }}</span>
                </div>
            @empty
                <div class="text-muted" style="font-size:.85rem;">
                    No locations yet. Souls get a location when members record the souls they won in the app (it uses the phone's GPS)
                    or with <em>Use my location</em> on the portal.
                </div>
            @endforelse
        </div></div>
    </div>
</div>

</div>
@endsection
