@extends('layouts.admin.master')

@section('title', 'Prayer Time')

@push('css')
<style>
    .pt-timer { background: linear-gradient(135deg, #1e2a3d, #3a4a63); color: #fff; border-radius: 18px; padding: 28px 20px; text-align: center; }
    .pt-timer .pt-label { letter-spacing: .12em; font-size: .78rem; text-transform: uppercase; opacity: .75; }
    .pt-clock { font-size: 4.2rem; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.1; margin: 10px 0 14px; }
    .pt-bar { height: 8px; border-radius: 6px; background: rgba(255,255,255,.18); overflow: hidden; margin: 0 auto 14px; max-width: 520px; }
    .pt-bar > div { height: 100%; width: 0; background: #4fc3f7; transition: width 1s linear; }
    .pt-note { color: #ffd54f; font-weight: 600; }
    .pt-done { background: linear-gradient(135deg, #3f9b4b, #66bb6a); }
    .pt-min { border: 1px solid rgba(255,255,255,.35); color: #fff; background: transparent; border-radius: 22px; padding: 6px 16px; margin: 4px; }
    .pt-min.active { background: #fff; color: #1e2a3d; font-weight: 600; }
    .pt-stat { border: 1px solid #e3e8f0; border-radius: 14px; padding: 14px 16px; background: #fff; }
    .pt-stat .v { font-size: 1.9rem; font-weight: 700; color: #1e66f5; }
    .pt-person { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid #f1f3f7; }
    .pt-avatar { width: 40px; height: 40px; border-radius: 50%; background: #e8edff; color: #3b5bdb; display: flex; align-items: center; justify-content: center; font-weight: 700; flex: none; }
    .pt-music { display: flex; gap: 8px; justify-content: center; align-items: center; flex-wrap: wrap; margin-top: 12px; }
    .pt-music select { max-width: 220px; }
</style>
@endpush

@section('content')

@component('components.breadcrumb')
    @slot('breadcrumb_title')
        <h3>Prayer Time</h3>
    @endslot
    <li class="breadcrumb-item">Evangelism</li>
    <li class="breadcrumb-item active">Prayer Time</li>
@endcomponent

<div class="container-fluid">
@foreach ($errors->all() as $error)
    <div class="alert alert-danger alert-dismissible fade show">{{ $error }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endforeach
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

<div class="row">
<div class="col-lg-8">
    {{-- Choose and start --}}
    <div class="pt-timer mb-3" id="ptStartBox">
        <div class="pt-label">Prayer Time</div>
        <h4 class="mt-2 mb-1 text-white">How long will you pray?</h4>
        <div id="ptMinutes" class="my-2">
            @foreach($data['options'] as $m)
                <button type="button" class="pt-min {{ $m == $data['default_minutes'] ? 'active' : '' }}" data-min="{{ $m }}">{{ $m }} min</button>
            @endforeach
        </div>
        <button type="button" class="btn btn-light btn-lg mt-2 px-5" id="ptStart"><i class="icofont icofont-ui-play"></i> Start Praying</button>
        <div class="small mt-3 opacity-75">Soft instrumental music plays while you pray. You can turn it off.</div>
    </div>

    {{-- Running --}}
    <div class="pt-timer mb-3" id="ptRunBox" style="display:none">
        <div class="pt-label">Prayer session in progress</div>
        <div class="pt-clock" id="ptClock">30:00</div>
        <div class="pt-bar"><div id="ptBar"></div></div>
        <div class="pt-note">🔒 Please stay on this page.</div>
        <div class="small opacity-75">Leaving this page stops the music; the timer keeps counting and you can come back.</div>
        <div class="pt-music">
            <button type="button" class="btn btn-sm btn-outline-light" id="ptMusicBtn"><i class="icofont icofont-music-alt"></i> <span>Music on</span></button>
            <select class="form-select form-select-sm" id="ptTrack">
                @foreach($data['tracks'] as $t)
                    <option value="{{ $t['url'] }}">{{ $t['title'] }}</option>
                @endforeach
            </select>
            <input type="range" min="0" max="1" step="0.05" value="0.6" id="ptVol" title="Volume" style="width:110px">
        </div>
        <button type="button" class="btn btn-outline-light btn-sm mt-3" id="ptStop">Stop early</button>
    </div>

    {{-- Finished --}}
    <div class="pt-timer pt-done mb-3" id="ptDoneBox" style="display:none">
        <div style="font-size:3rem">🎉</div>
        <h3 class="text-white" id="ptDoneTitle">Congratulations!</h3>
        <div id="ptDoneMsg"></div>
        <button type="button" class="btn btn-light mt-3 px-4" id="ptDismiss">Dismiss</button>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><div class="pt-stat"><div class="text-muted small">Praying now</div><div class="v" id="stNow">{{ $data['praying_now'] }}</div></div></div>
        <div class="col-6 col-md-3"><div class="pt-stat"><div class="text-muted small">Prayed today</div><div class="v" id="stToday">{{ $data['prayed_today'] }}</div></div></div>
        <div class="col-6 col-md-3"><div class="pt-stat"><div class="text-muted small">My sessions (month)</div><div class="v text-dark" id="stMine">{{ $data['my_sessions_month'] }}</div></div></div>
        <div class="col-6 col-md-3"><div class="pt-stat"><div class="text-muted small">My minutes (month)</div><div class="v text-dark" id="stMinutes">{{ $data['my_minutes_month'] }}</div></div></div>
    </div>

    @if($isAdmin)
    <div class="card">
        <div class="card-header pb-2"><h6 class="mb-0">Settings (super admin)</h6></div>
        <div class="card-body">
            <form method="POST" action="{{ route('prayer-time.settings') }}" enctype="multipart/form-data" class="row g-2">
                @csrf
                <div class="col-md-3">
                    <label class="form-label">Default minutes</label>
                    <input type="number" name="default_minutes" min="1" max="240" class="form-control" value="{{ $settings['default_minutes'] }}">
                </div>
                <div class="col-md-5">
                    <label class="form-label">Choices (minutes, comma separated)</label>
                    <input type="text" name="options" class="form-control" value="{{ implode(', ', $settings['options']) }}">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div class="form-check">
                        <input type="hidden" name="builtin_track" value="0">
                        <input class="form-check-input" type="checkbox" name="builtin_track" value="1" id="ptBuiltin" @checked($settings['builtin_track'] ?? true)>
                        <label class="form-check-label" for="ptBuiltin">Use the built-in music (Prayer focus, Soft worship pad)</label>
                    </div>
                </div>
                <div class="col-md-5">
                    <label class="form-label">Add instrumental music (mp3 / m4a, up to 25 MB)</label>
                    <input type="file" name="track" accept="audio/*" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Title</label>
                    <input type="text" name="track_title" class="form-control" maxlength="80" placeholder="e.g. Piano worship">
                </div>
                <div class="col-md-3 d-flex align-items-end"><button class="btn btn-primary w-100">Save settings</button></div>
                <div class="form-text">Use only music the church has the right to play.</div>
            </form>
            @if(!empty($settings['tracks']))
            <hr>
            <h6>Uploaded music</h6>
            @foreach($settings['tracks'] as $t)
                <form method="POST" action="{{ route('prayer-time.settings') }}" class="d-flex align-items-center gap-2 mb-2" onsubmit="return confirm('Remove {{ addslashes($t['title']) }}?')">
                    @csrf
                    <input type="hidden" name="default_minutes" value="{{ $settings['default_minutes'] }}">
                    <input type="hidden" name="options" value="{{ implode(',', $settings['options']) }}">
                    <input type="hidden" name="builtin_track" value="{{ ($settings['builtin_track'] ?? true) ? 1 : 0 }}">
                    <input type="hidden" name="remove_track" value="{{ $t['id'] }}">
                    <span class="flex-fill">{{ $t['title'] }}</span>
                    <audio controls preload="none" src="{{ asset('storage/'.$t['path']) }}" style="height:32px"></audio>
                    <button class="btn btn-sm btn-outline-danger">Remove</button>
                </form>
            @endforeach
            @endif
        </div>
    </div>
    @endif
</div>

<div class="col-lg-4">
    <div class="card">
        <div class="card-header pb-2"><h6 class="mb-0">Recently prayed</h6></div>
        <div class="card-body pt-2" id="ptRecent">
            @forelse($data['recent'] as $r)
                <div class="pt-person">
                    <div class="pt-avatar">{{ $r['initials'] }}</div>
                    <div class="flex-fill">
                        <div class="fw-semibold">{{ $r['name'] }}</div>
                        <div class="small text-muted">{{ $r['minutes'] }} min{{ $r['church'] ? ' · '.$r['church'] : '' }}</div>
                    </div>
                    <div class="small text-muted text-end">{{ $r['ago'] }}</div>
                </div>
            @empty
                <div class="text-muted">No one yet. Be the first to pray today!</div>
            @endforelse
        </div>
    </div>
</div>
</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const csrf = '{{ csrf_token() }}';
    const urls = {
        start: '{{ route('prayer-time.start') }}',
        finish: id => '{{ route('prayer-time.finish', '__ID__') }}'.replace('__ID__', id),
        overview: '{{ route('prayer-time.overview') }}',
    };
    const $ = id => document.getElementById(id);
    let session = @json($data['active']);
    let minutes = {{ (int) $data['default_minutes'] }};
    let tick = null, finishing = false;
    const audio = new Audio();
    audio.loop = true;
    let musicOn = localStorage.getItem('ptMusic') !== '0';
    const hasTracks = $('ptTrack').options.length > 0;
    if (!hasTracks) { $('ptMusicBtn').style.display = 'none'; $('ptTrack').style.display = 'none'; $('ptVol').style.display = 'none'; }
    const savedTrack = localStorage.getItem('ptTrack');
    if (savedTrack && [...$('ptTrack').options].some(o => o.value === savedTrack)) $('ptTrack').value = savedTrack;
    audio.volume = parseFloat(localStorage.getItem('ptVol') || '0.6');
    $('ptVol').value = audio.volume;

    function post(url, body) {
        return fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body || {})})
            .then(r => r.json().then(j => r.ok ? j : Promise.reject(j.message || 'Something went wrong.')));
    }
    function show(box) { ['ptStartBox', 'ptRunBox', 'ptDoneBox'].forEach(b => $(b).style.display = b === box ? '' : 'none'); }
    function mmss(s) { s = Math.max(0, Math.round(s)); return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); }
    function music() {
        $('ptMusicBtn').querySelector('span').textContent = musicOn ? 'Music on' : 'Music off';
        if (!hasTracks || !session || !musicOn) { audio.pause(); return; }
        if (audio.src !== $('ptTrack').value) audio.src = $('ptTrack').value;
        audio.play().catch(() => { musicOn = false; music(); });
    }
    function render() {
        if (!session) return;
        const end = new Date(session.ends_at).getTime(), start = new Date(session.started_at).getTime();
        const left = (end - Date.now()) / 1000;
        $('ptClock').textContent = mmss(left);
        $('ptBar').style.width = Math.min(100, (Date.now() - start) / (end - start) * 100) + '%';
        document.title = mmss(left) + ' · Prayer Time';
        if (left <= 0) finish();
    }
    function run() {
        show('ptRunBox'); render(); music();
        clearInterval(tick); tick = setInterval(render, 1000);
    }
    function finish(early) {
        if (finishing || !session) return;
        finishing = true; clearInterval(tick);
        post(urls.finish(session.id)).then(j => {
            audio.pause(); session = null;
            $('ptDoneTitle').textContent = j.session.completed ? 'Congratulations!' : 'Session ended';
            $('ptDoneMsg').textContent = j.message;
            $('ptDoneBox').classList.toggle('pt-done', j.session.completed);
            show('ptDoneBox'); document.title = 'Prayer Time'; refresh();
        }).catch(msg => alert(msg)).finally(() => finishing = false);
    }
    function refresh() {
        fetch(urls.overview, {headers: {'Accept': 'application/json'}}).then(r => r.json()).then(d => {
            $('stNow').textContent = d.praying_now; $('stToday').textContent = d.prayed_today;
            $('stMine').textContent = d.my_sessions_month; $('stMinutes').textContent = d.my_minutes_month;
            const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            $('ptRecent').innerHTML = d.recent.length ? d.recent.map(r => `<div class="pt-person"><div class="pt-avatar">${esc(r.initials)}</div><div class="flex-fill"><div class="fw-semibold">${esc(r.name)}</div><div class="small text-muted">${r.minutes} min${r.church ? ' · ' + esc(r.church) : ''}</div></div><div class="small text-muted text-end">${esc(r.ago)}</div></div>`).join('') : '<div class="text-muted">No one yet. Be the first to pray today!</div>';
        }).catch(() => {});
    }

    document.querySelectorAll('.pt-min').forEach(b => b.addEventListener('click', () => {
        document.querySelectorAll('.pt-min').forEach(x => x.classList.remove('active'));
        b.classList.add('active'); minutes = parseInt(b.dataset.min, 10);
    }));
    $('ptStart').addEventListener('click', () => {
        $('ptStart').disabled = true;
        post(urls.start, {minutes}).then(j => { session = j.session; run(); }).catch(msg => alert(msg)).finally(() => $('ptStart').disabled = false);
    });
    $('ptStop').addEventListener('click', () => { if (confirm('Stop your prayer session now?')) finish(true); });
    $('ptDismiss').addEventListener('click', () => show('ptStartBox'));
    $('ptMusicBtn').addEventListener('click', () => { musicOn = !musicOn; localStorage.setItem('ptMusic', musicOn ? '1' : '0'); music(); });
    $('ptTrack').addEventListener('change', () => { localStorage.setItem('ptTrack', $('ptTrack').value); audio.src = ''; music(); });
    $('ptVol').addEventListener('input', () => { audio.volume = parseFloat($('ptVol').value); localStorage.setItem('ptVol', audio.volume); });

    if (session) run();
    setInterval(refresh, 60000);
})();
</script>
@endpush
