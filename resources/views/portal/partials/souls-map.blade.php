{{--
    Map of where souls were won (Leaflet + OpenStreetMap, Tanzania view).
    Params: $mapId, $points (lat, lng, name, area, won_on, won_by, church, saved, came),
    $height (px, default 480). Heat layer shows where most souls were won;
    markers cluster when zoomed out.
--}}
@once
    @push('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.Default.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <style>
        .souls-map { width: 100%; border-radius: 12px; border: 1px solid #e3e8f0; z-index: 0; }
        .souls-map .leaflet-popup-content { font-size: .85rem; margin: 10px 12px; }
        .map-legend { background: #fff; padding: 6px 10px; border-radius: 8px; box-shadow: 0 1px 4px rgba(0,0,0,.2); font-size: .78rem; line-height: 1.6; }
        .map-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 5px; vertical-align: middle; }
    </style>
    @endpush
    @push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/leaflet.markercluster.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.heat/0.2.0/leaflet-heat.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script>
    window.drawSoulsMap = function (id, points) {
        var el = document.getElementById(id);
        if (!el || !window.L) return null;
        // Tanzania (with a little margin) until there are points to fit.
        var map = L.map(el, { scrollWheelZoom: false }).fitBounds([[-11.8, 29.3], [-0.9, 40.5]]);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(map);
        if (!points.length) return map;

        var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); };
        if (L.heatLayer) {
            L.heatLayer(points.map(function (p) { return [p.lat, p.lng, 1]; }), { radius: 28, blur: 22, maxZoom: 12, minOpacity: .35 }).addTo(map);
        }
        var cluster = L.markerClusterGroup ? L.markerClusterGroup({ showCoverageOnHover: false, maxClusterRadius: 45 }) : L.layerGroup();
        points.forEach(function (p) {
            var color = p.saved ? '#1fa971' : (p.came ? '#2e5aac' : '#7c5cd1');
            L.circleMarker([p.lat, p.lng], { radius: 7, color: '#fff', weight: 2, fillColor: color, fillOpacity: .95 })
                .bindPopup((p.photo ? '<a href="' + esc(p.photo) + '" target="_blank"><img src="' + esc(p.photo) + '" alt="" loading="lazy" style="display:block;width:220px;max-height:180px;object-fit:cover;border-radius:8px;margin-bottom:6px;"></a>' : '') +
                    '<strong>' + esc(p.name) + '</strong>' + (p.area ? ' &middot; ' + esc(p.area) : '') +
                    (p.phone ? '<br><a href="tel:' + esc(p.phone) + '">' + esc(p.phone) + '</a>' : '') +
                    '<br>Won ' + esc(p.won_on) + (p.won_by ? ' by ' + esc(p.won_by) : '') +
                    (p.church ? '<br>' + esc(p.church) : '') +
                    '<br>' + (p.saved ? 'Saved (member)' : (p.came ? 'Came to church' : 'Not yet in church')), { maxWidth: 240 })
                .addTo(cluster);
        });
        cluster.addTo(map);
        map.fitBounds(L.latLngBounds(points.map(function (p) { return [p.lat, p.lng]; })).pad(0.25), { maxZoom: 13 });

        var legend = L.control({ position: 'bottomleft' });
        legend.onAdd = function () {
            var d = L.DomUtil.create('div', 'map-legend');
            d.innerHTML = '<i style="background:#7c5cd1"></i>Not yet in church<br><i style="background:#2e5aac"></i>Came to church<br><i style="background:#1fa971"></i>Saved (member)';
            return d;
        };
        legend.addTo(map);
        return map;
    };
    </script>
    @endpush
@endonce

<div id="{{ $mapId }}" class="souls-map" style="height: {{ $height ?? 480 }}px;"></div>
@push('scripts')
<script>
    window.addEventListener('load', function () {
        window['{{ $mapId }}Map'] = window.drawSoulsMap(@json($mapId), @json($points));
    });
</script>
@endpush
