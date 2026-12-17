{{--
    Tabs between pages that share one menu item (e.g. Follow-up: by soul /
    by service). $tabs = [[menu key(s), route name, label, route params?], ...];
    a tab shows only to people who may open that page.
--}}
@php
    $menuAccessTabs = app(\App\Services\MenuAccess::class);
    $visibleTabs = collect($tabs)->filter(fn ($t) => $menuAccessTabs->can(auth()->user(), (array) $t[0]));
@endphp
@if($visibleTabs->count() > 1)
<ul class="nav nav-pills mb-3 page-tabs">
    @foreach($visibleTabs as $t)
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs($t[1]) ? 'active' : '' }}" href="{{ route($t[1], $t[3] ?? []) }}">{{ $t[2] }}</a>
        </li>
    @endforeach
</ul>
@endif
