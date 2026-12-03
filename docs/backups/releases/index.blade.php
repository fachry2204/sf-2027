@extends('layouts.app')

@section('title', 'Overview')

@php
    $number = fn ($value) => number_format($value, 0, ',', '.');
    $placeholder = URL::asset('build/images/album-placeholder.webp');
    $states = [
        'released' => [__('Distributed'), '#22c55e'],
        'processing' => [__('In process'), '#3b82f6'],
        'revision' => [__('Needs revision'), '#facc15'],
        'rejected' => [__('Rejected'), '#ef4444'],
    ];
    $badge = ['released' => 'released', 'pending' => 'processing', 'review' => 'processing', 'uploading' => 'processing', 'revision' => 'revision', 'rejected' => 'rejected'];
    $releaseUrl = fn ($release) => $platform
        ? (Gate::check('view-releases-all') ? route('v2.admin.release.show', $release->id) : null)
        : (current_user()->profile?->feature_aggregator ? route('v2.release.show', $release->id) : null);
    $listUrl = $platform ? route('v2.admin.release.index') : (current_user()->profile?->feature_aggregator ? route('v2.release.index') : null);

    $actions = [];
    if ($platform) {
        if (Gate::check('create-releases')) $actions[] = ['upload', __('Upload Release'), route('v2.admin.release.create')];
        if (Gate::check('view-users')) $actions[] = ['group', __('Users'), route('admin.users.index')];
        if (Gate::check('view-releases') && Gate::check('view-contracts')) $actions[] = ['description', __('Contracts'), route('admin.releases.contract.index')];
        if (Gate::check('broadcast')) $actions[] = ['campaign', 'Broadcast', route('admin.broadcast.index')];
    } else {
        if (current_user()->profile?->feature_aggregator) $actions[] = ['upload', __('Upload Release'), route('v2.release.create')];
        $actions[] = ['person', __('My Profile'), route('profile')];
        $actions[] = ['description', __('Contracts'), route('profile.contracts')];
        $actions[] = ['payments', __('Royalty'), route('home.earnings')];
    }
@endphp

@section('content')
<div class="ov">
    <header class="ov-top">
        <div class="ov-welcome">
            <p>{{ __('Welcome back,') }}</p>
            <h1>{{ current_user()->full_name }} <span aria-hidden="true">👋</span></h1>
            <p>{{ __('Manage your Soundfresh catalogue, distribution, publishing, and royalties.') }}</p>
        </div>
        <div class="ov-banner">
            <strong>SOUNDFRESH <span>Aggregator</span></strong>
            <p>{{ __('Music distribution to 100+ streaming platforms') }}</p>
            <ul aria-label="{{ __('Platforms') }}">
                <li><i class="bx bxl-spotify" style="color:#1ed760 !important" aria-hidden="true"></i>Spotify</li>
                <li><i class="bx bxl-apple" style="color:#fa4d6a !important" aria-hidden="true"></i>Apple Music</li>
                <li><i class="bx bxl-youtube" style="color:#ff0033 !important" aria-hidden="true"></i>YouTube Music</li>
                <li><i class="bx bxl-tiktok ov-tiktok" aria-hidden="true"></i>TikTok</li>
            </ul>
        </div>
    </header>

    @if ($announcements->isNotEmpty())
        <section class="ov-card ov-announcement" aria-label="{{ __('Announcements') }}">
            <span class="material-icons-outlined" aria-hidden="true">campaign</span>
            <strong>{{ $announcements->first()->title }}</strong>
            <button type="button" class="ov-link announcement-link" data-bs-toggle="modal" data-bs-target="#announcementModal"
                data-title="{{ $announcements->first()->title }}" data-content="{{ $announcements->first()->content }}">{{ __('Read') }}</button>
        </section>
    @endif

    <section class="ov-kpis{{ count($cards) === 4 ? ' four' : '' }}" aria-label="{{ $platform ? __('Platform summary') : __('Your summary') }}">
        @foreach ($cards as $card)
            <article class="ov-card ov-kpi">
                <span class="ov-icon {{ $card['tone'] }} material-icons-outlined" aria-hidden="true">{{ $card['icon'] }}</span>
                <div>
                    <h2>{{ $card['label'] }}</h2>
                    <strong>{{ !empty($card['money']) ? 'Rp' : '' }}{{ $number($card['value']) }}</strong>
                    @if (array_key_exists('added', $card))
                        <small class="{{ $card['added'] ? 'up' : '' }}">+{{ $number($card['added']) }} {{ __('(last 7 days)') }}</small>
                    @elseif ($card['change'] !== null)
                        <small class="{{ $card['change'] >= 0 ? 'up' : 'down' }}">{{ $card['change'] >= 0 ? '↑ +' : '↓ ' }}{{ number_format($card['change'], 1, ',', '.') }}% {{ __('vs previous month') }}</small>
                    @else
                        <small>{{ __('No comparison yet') }}</small>
                    @endif
                </div>
            </article>
        @endforeach
    </section>

    <div class="ov-grid">
        <div class="ov-main">
            <section class="ov-card">
                <div class="ov-head">
                    <h2>{{ __('Streams & Royalty Performance') }}</h2>
                    <div class="ov-tabs" role="group" aria-label="{{ __('Chart data') }}">
                        @if ($money)
                        <button type="button" data-chart="streams" aria-pressed="true">Streams</button>
                        @endif
                        <button type="button" data-chart="tracks" aria-pressed="{{ $money ? 'false' : 'true' }}">Track</button>
                        <button type="button" data-chart="releases" aria-pressed="false">{{ __('Catalogue') }}</button>
                        @if ($money)
                        <button type="button" data-chart="revenue" aria-pressed="false">{{ __('Royalty') }}</button>
                        @endif
                    </div>
                </div>
                @if (count($chart['labels']))
                    <div id="ov-chart" class="ov-bars" role="group" aria-label="{{ __('Streams & Royalty Performance') }}"></div>
                @else
                    <p class="ov-empty">{{ __('No streaming data is available yet.') }}</p>
                @endif
            </section>

            @if ($showReleases)
                <section class="ov-card" id="releases" data-loading="{{ __('Loading data...') }}">
                    <div class="ov-head">
                        <h2>{{ __('Latest Releases') }}</h2>
                        <nav class="ov-tabs" aria-label="{{ __('Filter releases') }}">
                            @foreach (['all' => __('All'), 'processing' => __('In process'), 'released' => __('Distributed'), 'rejected' => __('Rejected')] as $key => $label)
                                @continue($releasedOnly && in_array($key, ['processing', 'rejected']))
                                <a href="{{ route($platform ? 'admin.home' : 'home', $key === 'all' ? [] : ['releases' => $key]) }}#releases" @if($filter === $key) aria-current="true" @endif>{{ $label }}</a>
                            @endforeach
                        </nav>
                    </div>
                    @if ($recentReleases->isEmpty())
                        <p class="ov-empty">{{ __('No releases yet.') }}</p>
                    @else
                        <div class="table-responsive">
                            <table class="table ov-table align-middle mb-0">
                                <thead><tr><th>#</th><th>{{ __('Release title') }}</th><th>{{ __('Artist') }}</th><th>{{ __('Type') }}</th><th>{{ __('Submitted') }}</th><th>Status</th><th><span class="visually-hidden">{{ __('Open') }}</span></th></tr></thead>
                                <tbody>
                                    @foreach ($recentReleases as $release)
                                        @php
                                            $artists = collect((array) $release->primaryartists)->map(fn ($a) => is_object($a) ? ($a->name ?? null) : (is_string($a) ? $a : null))->filter()->implode(', ');
                                            $state = $badge[$release->status] ?? 'processing';
                                        @endphp
                                        <tr>
                                            <td>{{ $loop->iteration }}</td>
                                            <td><span class="ov-title"><img src="{{ $release->thumbnail_url ?: $placeholder }}" alt="" width="38" height="38" onerror="this.onerror=null;this.src='{{ $placeholder }}';"><strong>{{ $release->title ?: '-' }}</strong></span></td>
                                            <td>{{ $artists ?: '-' }}</td>
                                            <td>{{ ucfirst($release->type) }}</td>
                                            <td>{{ $release->created_at?->translatedFormat('d M Y, H:i') }}</td>
                                            <td><span class="ov-status {{ $state }}">{{ $states[$state][0] }}</span></td>
                                            <td>@if ($url = $releaseUrl($release))<a class="ov-open" href="{{ $url }}" aria-label="{{ __('Open') }} {{ $release->title }}"><span class="material-icons-outlined" aria-hidden="true">chevron_right</span></a>@endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    @if ($listUrl)<p class="ov-more"><a class="ov-link" href="{{ $listUrl }}">{{ __('View all') }} →</a></p>@endif
                </section>
            @endif

            @if ($mostplayed->isNotEmpty())
                <section class="ov-card">
                    <div class="ov-head"><h2>{{ __('Top performing songs') }}</h2><a class="ov-link" href="{{ route('analytics.index') }}">{{ __('View analytics') }} →</a></div>
                    <div class="table-responsive">
                        <table class="table ov-table align-middle mb-0">
                            <thead><tr><th>#</th><th>{{ __('Song') }}</th><th class="text-end">Streams</th><th class="text-end">{{ __('Royalty (Rp)') }}</th></tr></thead>
                            <tbody>
                                @foreach ($mostplayed as $row)
                                    <tr><td>{{ $loop->iteration }}</td><td><strong>{{ $row['track']->title }}</strong></td><td class="text-end">{{ $number($row['streams']) }}</td><td class="text-end">{{ $number($row['revenue']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        <div class="ov-side">
            @if ($showReleases)
                <section class="ov-card">
                    <div class="ov-head"><h2>{{ __('Distribution Status') }}</h2></div>
                    @php
                        // A tilted pie with thickness: side layers are drawn first (back to front), then every top face.
                        $total = $distribution->sum();
                        $angle = -M_PI / 2;
                        $slices = [];
                        $sides = ['released' => '#15803d', 'processing' => '#1d4ed8', 'revision' => '#a16207', 'rejected' => '#b91c1c'];
                        foreach ($states as $key => [$label, $color]) {
                            if (!$total || !$distribution[$key]) continue;
                            $sweep = $distribution[$key] / $total * 2 * M_PI;
                            [$end, $middle] = [$angle + $sweep, $angle + $sweep / 2];
                            $point = fn ($a) => round(100 + 90 * cos($a), 3).' '.round(66 + 56 * sin($a), 3);
                            $slices[$key] = [
                                'path' => $distribution[$key] === $total ? 'M100 10a90 56 0 1 1 -.01 0Z' : 'M100 66L'.$point($angle).'A90 56 0 '.($sweep > M_PI ? 1 : 0).' 1 '.$point($end).'Z',
                                'x' => round(cos($middle) * 9, 2), 'y' => round(sin($middle) * 6 - 9, 2), 'depth' => sin($middle),
                                'color' => $color, 'side' => $sides[$key],
                                'at' => round(100 + 58 * cos($middle), 2).' '.round(66 + 36 * sin($middle), 2), // where its box points
                                'text' => $label.': '.$number($distribution[$key]).' ('.number_format($distribution[$key] / $total * 100, 1, ',', '.').'%)',
                            ];
                            $angle = $end;
                        }
                        $backToFront = collect($slices)->sortBy('depth');
                    @endphp
                    <div class="ov-pie">
                        @if ($slices)
                            <svg viewBox="0 0 200 146" role="group" aria-label="{{ __('Distribution Status') }}">
                                @foreach ($backToFront as $key => $slice)
                                    <g class="ov-slice" data-slice="{{ $key }}" style="--x:{{ $slice['x'] }}px;--y:{{ $slice['y'] }}px" aria-hidden="true">
                                        @for ($depth = 18; $depth > 0; $depth -= 1.5)
                                            <path d="{{ $slice['path'] }}" fill="{{ $slice['side'] }}" transform="translate(0 {{ $depth }})"/>
                                        @endfor
                                    </g>
                                @endforeach
                                @foreach ($backToFront as $key => $slice)
                                    <g class="ov-slice" data-slice="{{ $key }}" data-at="{{ $slice['at'] }}" style="--x:{{ $slice['x'] }}px;--y:{{ $slice['y'] }}px">
                                        <path class="ov-top-face" d="{{ $slice['path'] }}" fill="{{ $slice['color'] }}" tabindex="0" role="img" aria-label="{{ $slice['text'] }}"/>
                                    </g>
                                @endforeach
                            </svg>
                        @else
                            <p class="ov-empty">{{ __('No releases yet.') }}</p>
                        @endif
                        <ul>
                            @foreach ($states as $key => [$label, $color])
                                <li data-slice="{{ $key }}" data-label="{{ $label }}" data-value="{{ $number($distribution[$key]) }}" data-percent="{{ number_format($total ? $distribution[$key] / $total * 100 : 0, 1, ',', '.') }}%" data-color="{{ $color }}"><i style="background:{{ $color }}"></i>{{ $label }}<strong>{{ $number($distribution[$key]) }}</strong><span>{{ number_format($total ? $distribution[$key] / $total * 100 : 0, 1, ',', '.') }}%</span></li>
                            @endforeach
                        </ul>
                        <div class="ov-tip" aria-hidden="true" hidden><i></i><span></span><strong></strong><small></small></div>
                        <p class="ov-pie-total">{{ __('Active Releases') }}<strong>{{ $number($distribution['released']) }}</strong></p>
                    </div>
                </section>
            @endif

            @if ($actions)
                <section class="ov-card">
                    <div class="ov-head"><h2>{{ __('Quick Actions') }}</h2></div>
                    <div class="ov-actions">
                        @foreach ($actions as [$icon, $label, $url])
                            <a href="{{ $url }}" @class(['primary' => $loop->first])><span class="material-icons-outlined" aria-hidden="true">{{ $icon }}</span>{{ $label }}</a>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="ov-card">
                <div class="ov-head"><h2>{{ __('Notifications & Tasks') }}</h2><a class="ov-link" href="{{ route('notifications.index') }}">{{ __('View all') }} →</a></div>
                <ul class="ov-feed">
                    @if ($tasks['review'])
                        <li><span class="ov-icon violet material-icons-outlined" aria-hidden="true">fact_check</span><a href="{{ route('v2.admin.release.index') }}">{{ __(':count releases waiting for review', ['count' => $tasks['review']]) }}</a></li>
                    @endif
                    @if ($tasks['revision'] && $listUrl)
                        <li><span class="ov-icon amber material-icons-outlined" aria-hidden="true">edit_note</span><a href="{{ $listUrl }}">{{ __(':count releases need revision', ['count' => $tasks['revision']]) }}</a></li>
                    @endif
                    @foreach ($notifications as $notification)
                        <li><span class="ov-icon blue material-icons-outlined" aria-hidden="true">notifications</span><div><strong>{{ $notification->data['subject'] ?? '-' }}</strong><small>{{ $notification->created_at->diffForHumans() }}</small></div></li>
                    @endforeach
                    @if (!$tasks['review'] && !($tasks['revision'] && $listUrl) && $notifications->isEmpty())
                        <li class="ov-empty">{{ __('Nothing needs your attention.') }}</li>
                    @endif
                </ul>
            </section>
        </div>
    </div>
    @yield('extra')
</div>

<div class="modal fade" id="announcementModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="modal-announcement-title"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
            <div class="modal-body" id="modal-announcement-content" style="white-space:pre-line"></div>
        </div>
    </div>
</div>
@endsection

@push('css')
<style>
html[data-bs-theme] body.sf-app .main-wrapper .main-content:has(.ov) { max-width:1640px !important; margin-inline:auto; }
.ov { color:var(--ref-text); }
.ov h1, .ov h2, .ov strong { color:var(--ref-text) !important; }
.ov-card { background:var(--ref-card); border:1px solid var(--ref-line); border-radius:18px; padding:18px; box-shadow:0 8px 24px rgba(0,0,0,.05); min-width:0; }
.ov-top { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1.35fr); gap:16px; align-items:center; margin-bottom:16px; }
.ov-welcome p { margin:0; color:var(--sf-muted); font-size:15px; } .ov-welcome h1 { margin:2px 0 6px; font-size:clamp(22px,2.4vw,32px); font-weight:800; overflow-wrap:anywhere; }
.ov-banner { position:relative; overflow:hidden; min-height:128px; padding:18px 22px; border-radius:18px; color:#fff; background:linear-gradient(90deg,#9a3412,#c2410c); }
html[data-bs-theme] body.sf-app .ov-banner :is(strong, span, p, li) { color:#fff !important; }
.ov-banner strong { display:block; font-size:20px; } .ov-banner strong span { font-weight:400; }
.ov-banner p { margin:4px 0 12px; color:#fff; }
.ov-banner > * { position:relative; z-index:1; max-width:76%; }
/* Crop of the headphones from the studio photo, faded into the orange. */
.ov-banner::after { content:''; position:absolute; top:0; right:0; bottom:0; width:34%; background:url('{{ asset('images/soundfresh-account-pending-bg.webp') }}') 0 -335px / 1080px auto; -webkit-mask-image:linear-gradient(90deg,transparent,#000 45%); mask-image:linear-gradient(90deg,transparent,#000 45%); }
.ov-banner ul { display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin:0; padding:0; list-style:none; font-size:12px; font-weight:700; }
/* Dark chips so every brand colour stays readable on the orange. */
.ov-banner li { display:inline-flex; align-items:center; gap:6px; padding:5px 11px; border-radius:99px; background:#0b0b0c; }
.ov-banner li i { font-size:18px; }
.ov-banner li i.ov-tiktok { color:#fff !important; text-shadow:-1.5px -1px 0 #25f4ee, 1.5px 1px 0 #fe2c55; }
.ov-announcement { display:flex; align-items:center; gap:12px; margin-bottom:16px; padding:12px 18px; } .ov-announcement strong { flex:1; }
.ov-announcement > .material-icons-outlined { color:#ff7900; }
/* Five cards: one row when there is room, otherwise 3+2 (four cards: 2+2), never a lone card. */
.ov { container-type:inline-size; }
.ov-kpis { display:flex; flex-wrap:wrap; gap:14px; margin-bottom:16px; } .ov-kpis > .ov-kpi { flex:1 1 30%; }
.ov-kpis.four > .ov-kpi { flex-basis:40%; }
/* From laptop width up, all cards share one row and get compact. */
@container (min-width:880px) {
    .ov-kpis { gap:10px; }
    .ov-kpis > .ov-kpi, .ov-kpis.four > .ov-kpi { flex:1 1 0; min-width:0; padding:12px 10px; gap:8px; }
}
@container (min-width:880px) and (max-width:1149px) { .ov-kpis > .ov-kpi { flex-direction:column; align-items:stretch; } .ov-kpis .ov-kpi .ov-icon { flex:0 0 36px; width:36px; height:36px; font-size:20px !important; } }
@container (max-width:640px) { .ov-kpis > .ov-kpi, .ov-kpis.four > .ov-kpi { flex-basis:100%; } }
.ov-kpi { display:flex; gap:12px; align-items:center; padding:16px 14px; } .ov-kpi .ov-icon { flex-basis:44px; width:44px; height:44px; font-size:23px !important; } .ov-kpi > div { flex:1; min-width:0; container-type:inline-size; }
.ov-kpi h2 { margin:0; font-size:12px; font-weight:500; }
/* A number never breaks across lines: it shrinks with its card instead. */
.ov-kpi strong { display:block; font-size:clamp(13px,10.5cqi,23px); font-weight:800; line-height:1.35; white-space:nowrap; }
.ov-kpi small { font-size:11px; color:var(--sf-muted) !important; } .ov-kpi small.up { color:#16a34a !important; } .ov-kpi small.down { color:#ef4444 !important; }
.ov-icon { display:grid !important; place-items:center; flex:0 0 46px; width:46px; height:46px; border-radius:12px; color:#fff !important; font-size:24px !important; }
.ov-icon.orange { background:#ea580c; } .ov-icon.pink { background:#db2777; } .ov-icon.violet { background:#7c3aed; } .ov-icon.green { background:#16a34a; } .ov-icon.amber { background:#d97706; } .ov-icon.blue { background:#2563eb; }
.ov-grid { display:grid; grid-template-columns:minmax(0,2fr) minmax(0,1fr); gap:16px; align-items:start; }
.ov-main, .ov-side { display:grid; grid-template-columns:minmax(0,1fr); gap:16px; min-width:0; }
/* Columns with a front, a top and a side face. --d is the thickness. */
.ov-bars { --d:12px; position:relative; display:grid; grid-template-columns:auto minmax(0,1fr); column-gap:10px; padding-top:18px; }
.ov-axis { position:relative; height:260px; min-width:34px; font-size:11px; }
.ov-axis span { position:absolute; right:0; transform:translateY(50%); white-space:nowrap; }
.ov-axis span:first-child { position:static; visibility:hidden; transform:none; display:block; height:0; }
.ov-plot { position:relative; display:flex; align-items:flex-end; height:260px; padding-right:var(--d); border-bottom:1px solid var(--ref-line); }
.ov-plot > hr { position:absolute; left:0; right:0; margin:0; border:0; border-top:1px solid var(--ref-line); opacity:.8; }
.ov-column { flex:1; display:flex; justify-content:center; align-items:flex-end; height:100%; min-width:0; }
.ov-bar { position:relative; width:min(48px,55%); background:var(--c); cursor:pointer; outline:none; transition:transform .18s ease-out; filter:drop-shadow(0 8px 6px rgba(15,23,42,.28)); }
.ov-bar::before, .ov-bar::after { content:''; position:absolute; background:var(--c); }
.ov-bar::before { left:0; bottom:100%; width:100%; height:var(--d); transform-origin:bottom; transform:skewX(-45deg); filter:brightness(1.25); }
.ov-bar::after { left:100%; top:0; width:var(--d); height:100%; transform-origin:left; transform:skewY(-45deg); filter:brightness(.68); }
.ov-bar:hover, .ov-bar:focus-visible { transform:translateY(-7px); }
.ov-bar:focus-visible { box-shadow:inset 0 0 0 2px #fff; }
.ov-bar[data-empty] { visibility:hidden; }
html[data-bs-theme="dark"] .ov-bar { filter:drop-shadow(0 0 7px rgba(255,255,255,.22)); }
.ov-months { grid-column:2; display:flex; padding:6px var(--d) 0 0; font-size:11px; } .ov-months span { flex:1; text-align:center; min-width:0; }
.ov-bars .ov-tip { grid-template-columns:auto; text-align:center; transform:translate(-50%,-100%); }
@media (max-width:575px) { .ov-bars { --d:7px; column-gap:6px; } .ov-axis, .ov-months { font-size:9px; } }
@media (prefers-reduced-motion:reduce) { .ov-bar { transition:none; } }
.ov-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; margin-bottom:12px; }
/* The light theme tints anything with "head" in its class; this row is not a table header. */
html[data-bs-theme] body.sf-app .ov .ov-card div.ov-head.ov-head.ov-head.ov-head.ov-head { background:transparent !important; border:0 !important; }
.ov-head h2 { margin:0; font-size:17px; font-weight:800; }
.ov-tabs { display:flex; flex-wrap:wrap; gap:4px; padding:4px; border-radius:99px; background:var(--ref-bg); }
.ov-tabs > * { min-height:32px; display:inline-flex; align-items:center; padding:0 14px; border:0; border-radius:99px; background:none; color:var(--ref-text) !important; font-size:12px; font-weight:700; }
html[data-bs-theme] body.sf-app .ov-tabs > :is([aria-pressed="true"], [aria-current="true"]) { background:#c2410c !important; color:#fff !important; }
/* Keeps the hidden column label inside the scroll area; otherwise it widens the whole page on phones. */
.ov .table-responsive { position:relative; }
.ov-table { --bs-table-bg:transparent; --bs-table-color:var(--ref-text); font-size:13px; }
.ov-table :is(th, td) { white-space:nowrap; padding-inline:7px; }
.ov-table td:is(:nth-child(2), :nth-child(3)) { white-space:normal; min-width:120px; overflow-wrap:anywhere; }
.ov-title { display:flex; align-items:center; gap:10px; } .ov-title img { border-radius:8px; object-fit:cover; }
.ov-status { display:inline-block; padding:4px 10px; border-radius:99px; font-size:11px; font-weight:700; color:var(--ref-text); border:1px solid; }
.ov-status.released { border-color:#22c55e; background:rgba(34,197,94,.14); } .ov-status.processing { border-color:#3b82f6; background:rgba(59,130,246,.16); }
.ov-status.revision { border-color:#facc15; background:rgba(250,204,21,.16); } .ov-status.rejected { border-color:#ef4444; background:rgba(239,68,68,.14); }
/* More specific than the light theme, which otherwise paints these badges white. */
html[data-bs-theme] body.sf-app .ov .ov-table .ov-status.released { border-color:#16a34a !important; background:rgba(34,197,94,.18) !important; }
html[data-bs-theme] body.sf-app .ov .ov-table .ov-status.processing { border-color:#2563eb !important; background:rgba(59,130,246,.18) !important; }
html[data-bs-theme] body.sf-app .ov .ov-table .ov-status.revision { border-color:#ca8a04 !important; background:rgba(250,204,21,.28) !important; }
html[data-bs-theme] body.sf-app .ov .ov-table .ov-status.rejected { border-color:#dc2626 !important; background:rgba(239,68,68,.18) !important; }
.ov-open { display:grid; place-items:center; width:36px; height:36px; color:var(--ref-text) !important; }
.ov-link { border:0; background:none; padding:0; color:#ea580c !important; font-size:13px; font-weight:700; }
.ov-more { margin:12px 0 0; text-align:right; }
.ov-loading { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:12px; min-height:320px; color:var(--sf-muted); font-size:13px; }
.ov-loading::before { content:''; width:38px; height:38px; border:4px solid var(--ref-line); border-top-color:#ff7900; border-radius:50%; animation:ov-spin .8s linear infinite; }
@keyframes ov-spin { to { transform:rotate(360deg); } }
@media (prefers-reduced-motion:reduce) { .ov-loading::before { animation-duration:2.4s; } }
.ov-empty { margin:0; padding:24px 0; text-align:center; color:var(--sf-muted); list-style:none; justify-content:center; }
.ov-pie svg { display:block; width:min(100%,250px); height:auto; margin:6px auto 14px; overflow:visible; filter:drop-shadow(0 10px 10px rgba(15,23,42,.3)); }
/* On the dark theme the pie sits in a soft white light instead. */
html[data-bs-theme="dark"] .ov-pie svg { filter:drop-shadow(0 0 8px rgba(255,255,255,.35)) drop-shadow(0 8px 18px rgba(255,255,255,.18)); }
.ov-slice { transition:transform .18s ease-out; }
.ov-top-face { stroke:rgba(255,255,255,.55); stroke-width:.8; cursor:pointer; outline:none; }
.ov-top-face:focus-visible { stroke:#fff; stroke-width:2.5; }
/* Pointing at a slice, or at its name below, lifts the whole piece with its thickness. */
.ov-pie:has([data-slice="released"]:hover) .ov-slice[data-slice="released"], .ov-pie:has([data-slice="released"]:focus-within) .ov-slice[data-slice="released"],
.ov-pie:has([data-slice="processing"]:hover) .ov-slice[data-slice="processing"], .ov-pie:has([data-slice="processing"]:focus-within) .ov-slice[data-slice="processing"],
.ov-pie:has([data-slice="revision"]:hover) .ov-slice[data-slice="revision"], .ov-pie:has([data-slice="revision"]:focus-within) .ov-slice[data-slice="revision"],
.ov-pie:has([data-slice="rejected"]:hover) .ov-slice[data-slice="rejected"], .ov-pie:has([data-slice="rejected"]:focus-within) .ov-slice[data-slice="rejected"] { transform:translate(var(--x), var(--y)); }
.ov-pie { position:relative; }
.ov-tip { position:absolute; z-index:5; display:grid; grid-template-columns:10px auto; column-gap:8px; align-items:center; padding:9px 14px; border:1px solid var(--ref-line); border-radius:12px; background:var(--ref-card); color:var(--ref-text); box-shadow:0 10px 24px rgba(0,0,0,.35); font-size:12px; line-height:1.4; white-space:nowrap; pointer-events:none; }
.ov-tip[hidden] { display:none; }
.ov-tip i { width:10px; height:10px; border-radius:50%; }
.ov-tip strong { grid-column:2; font-size:18px; font-weight:800; } .ov-tip small { grid-column:2; color:var(--sf-muted); font-size:11px; }
.ov-bars .ov-tip strong, .ov-bars .ov-tip small { grid-column:1; }
.ov-pie ul { margin:0; padding:0; list-style:none; font-size:13px; }
.ov-pie li { display:grid; grid-template-columns:10px minmax(0,1fr) auto 52px; align-items:center; gap:10px; padding:6px 8px; border-radius:8px; }
.ov-pie li:hover { background:var(--ref-bg); }
.ov-pie li i { width:10px; height:10px; border-radius:50%; } .ov-pie li span { color:var(--sf-muted); text-align:right; }
.ov-pie-total { display:flex; justify-content:space-between; margin:8px 0 0; padding:10px 8px 0; border-top:1px solid var(--ref-line); font-size:13px; font-weight:700; }
@media (prefers-reduced-motion:reduce) { .ov-slice { transition:none; } }
.ov-actions { display:grid; grid-auto-flow:column; grid-auto-columns:minmax(0,1fr); gap:8px; }
.ov-actions a { display:grid; justify-items:center; align-content:center; gap:5px; min-height:68px; padding:8px 4px; border:1px solid var(--ref-line); border-radius:12px; color:var(--ref-text) !important; font-size:11px; line-height:1.3; font-weight:700; text-align:center; text-decoration:none; overflow-wrap:anywhere; } .ov-actions .material-icons-outlined { font-size:20px; }
.ov-actions a:hover { border-color:#ff7900; } 
/* The light theme recolours every plain link, so this has to be more specific than that rule. */
html[data-bs-theme] body.sf-app .ov .ov-actions a.primary[href]:not(.btn):not(.nav-link):not([class*="button"]):not([class*="badge"]),
html[data-bs-theme] body.sf-app .ov .ov-actions a.primary[href] span { border-color:#c2410c; background:#c2410c !important; color:#fff !important; -webkit-text-fill-color:#fff; }
.ov-feed { margin:0; padding:0; list-style:none; }
.ov-feed li { display:flex; align-items:center; gap:12px; padding:10px 0; border-top:1px solid var(--ref-line); font-size:13px; } .ov-feed li:first-child { border-top:0; }
.ov-feed .ov-icon { flex-basis:36px; width:36px; height:36px; font-size:19px !important; }
.ov-feed a { color:var(--ref-text) !important; font-weight:700; } .ov-feed small { display:block; color:var(--sf-muted) !important; }
.ov a:focus-visible, .ov button:focus-visible { outline:2px solid #ff7900; outline-offset:2px; }
/* The light theme repaints plain links and anything with "card" in its class; these are more specific. */
html[data-bs-theme] body.sf-app .ov .ov-tabs > a[href][aria-current="true"]:not(.btn):not(.nav-link):not([class*="button"]):not([class*="badge"]) { background:#c2410c !important; color:#fff !important; -webkit-text-fill-color:#fff; }
html[data-bs-theme="light"] body.sf-app .ov .ov-link[class] { color:#b93c06 !important; -webkit-text-fill-color:#b93c06; }
html[data-bs-theme="light"] body.sf-app .ov-announcement > .material-icons-outlined { color:#b93c06 !important; }
@media (max-width:575px) { .ov-banner > * { max-width:100%; } .ov-banner::after { opacity:.25; } }
@media (max-width:1199px) { .ov-top, .ov-grid { grid-template-columns:minmax(0,1fr); } }
</style>
@endpush

@push('script')
<script type="application/json" id="ov-data">@json($chart)</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var chart = JSON.parse(document.getElementById('ov-data').textContent);
    // Real figures everywhere, written the same way as on the cards; never shortened.
    var full = function (value) { return value == null ? '' : Math.round(value).toLocaleString('id-ID'); };
    var colors = { streams: '#ff7900', tracks: '#8b5cf6', releases: '#22c55e', revenue: '#38bdf8' };
    var holder = document.getElementById('ov-chart');

    function el(tag, className, content) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (content !== undefined) node.textContent = content;
        return node;
    }
    // One series per tab, each on its own scale rounded up to a clean figure.
    function draw(kind) {
        if (!holder) return;
        var values = chart[kind].map(Number), highest = Math.max.apply(null, values.concat(1));
        var magnitude = Math.pow(10, Math.floor(Math.log10(highest / 4 || 1)));
        var step = Math.max(1, [1, 2, 2.5, 5, 10].map(function (m) { return m * magnitude; }).find(function (v) { return v * 4 >= highest; }));
        var top = step * 4;
        var axis = el('div', 'ov-axis'), plot = el('div', 'ov-plot'), months = el('div', 'ov-months'), tip = el('div', 'ov-tip');
        tip.hidden = true;
        axis.append(el('span', '', full(top)));
        for (var i = 0; i <= 4; i++) {
            var mark = el('span', '', full(step * i)), line = el('hr');
            mark.style.bottom = line.style.bottom = (i * 25) + '%';
            axis.append(mark);
            if (i) plot.append(line);
        }
        values.forEach(function (value, index) {
            var column = el('div', 'ov-column'), bar = el('div', 'ov-bar');
            bar.style.setProperty('--c', colors[kind]);
            bar.style.height = (value / top * 100) + '%';
            if (!value) bar.dataset.empty = '';
            bar.tabIndex = 0;
            bar.setAttribute('role', 'img');
            bar.setAttribute('aria-label', chart.labels[index] + ': ' + full(value) + ' ' + chart.names[kind]);
            var show = function () {
                tip.replaceChildren(el('span', '', chart.labels[index]), el('strong', '', full(value)), el('small', '', chart.names[kind]));
                tip.hidden = false;
                var box = holder.getBoundingClientRect(), at = bar.getBoundingClientRect();
                var half = tip.offsetWidth / 2;
                tip.style.left = Math.min(Math.max(half, at.left - box.left + at.width / 2), box.width - half) + 'px';
                tip.style.top = Math.max(tip.offsetHeight, at.top - box.top - 18) + 'px';
            };
            var hide = function () { tip.hidden = true; };
            bar.addEventListener('pointerenter', show); bar.addEventListener('focus', show);
            bar.addEventListener('pointerleave', hide); bar.addEventListener('blur', hide);
            column.append(bar); plot.append(column);
            months.append(el('span', '', chart.labels[index]));
        });
        holder.replaceChildren(axis, plot, months, tip);
    }
    draw(document.querySelector('[data-chart][aria-pressed="true"]')?.dataset.chart || 'tracks');
    document.querySelectorAll('[data-chart]').forEach(function (button) {
        button.addEventListener('click', function () {
            document.querySelectorAll('[data-chart]').forEach(function (b) { b.setAttribute('aria-pressed', b === button); });
            draw(button.dataset.chart);
        });
    });

    // A rounded box with the figures, next to the pointer (or above the pie for keyboard users).
    var pie = document.querySelector('.ov-pie'), tip = pie && pie.querySelector('.ov-tip');
    function showTip(target, x, y) {
        var row = pie.querySelector('li[data-slice="' + target.closest('[data-slice]').dataset.slice + '"]');
        if (!pie.querySelector('.ov-slice[data-slice="' + row.dataset.slice + '"]')) { tip.hidden = true; return; }
        tip.querySelector('i').style.background = row.dataset.color;
        tip.querySelector('span').textContent = row.dataset.label;
        tip.querySelector('strong').textContent = row.dataset.value;
        tip.querySelector('small').textContent = row.dataset.percent;
        tip.hidden = false;
        var box = pie.getBoundingClientRect(), left, top;
        if (x === undefined) {
            // From the list or the keyboard the box sits on the slice itself, not over the words.
            var slice = pie.querySelector('.ov-slice[data-at][data-slice="' + row.dataset.slice + '"]');
            var svg = pie.querySelector('svg'), point = svg.createSVGPoint(), at = slice.dataset.at.split(' ');
            point.x = Number(at[0]); point.y = Number(at[1]);
            var spot = point.matrixTransform(svg.getScreenCTM());
            left = spot.x - box.left - tip.offsetWidth / 2;
            top = spot.y - box.top - tip.offsetHeight - 12;
        } else {
            left = x - box.left + 14;
            if (left + tip.offsetWidth > box.width) left = x - box.left - tip.offsetWidth - 14;
            top = y - box.top - tip.offsetHeight - 10;
        }
        tip.style.left = Math.min(Math.max(0, left), box.width - tip.offsetWidth) + 'px';
        tip.style.top = top + 'px';
    }
    if (tip) {
        pie.addEventListener('pointermove', function (event) {
            var target = event.target.closest('.ov-top-face, li[data-slice]');
            if (!target) tip.hidden = true;
            else if (target.matches('li')) showTip(target); // no slice for a status with nothing in it
            else showTip(target, event.clientX, event.clientY);
        });
        pie.addEventListener('pointerleave', function () { tip.hidden = true; });
        pie.addEventListener('focusin', function (event) { if (event.target.matches('.ov-top-face')) showTip(event.target); });
        pie.addEventListener('focusout', function () { tip.hidden = true; });
    }

    // A release tab shows a loading state, then swaps only this card. Without JavaScript the links still work.
    var releaseRequest;
    document.addEventListener('click', async function (event) {
        var link = event.target.closest('#releases .ov-tabs a');
        if (!link || event.button || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        var card = document.getElementById('releases');
        releaseRequest?.abort();
        var request = releaseRequest = new AbortController();
        card.querySelectorAll('.ov-tabs a').forEach(function (tab) { tab.toggleAttribute('aria-current', tab === link); if (tab === link) tab.setAttribute('aria-current', 'true'); });
        card.querySelectorAll('.ov-head ~ *').forEach(function (node) { node.remove(); });
        var loading = document.createElement('div');
        loading.className = 'ov-loading'; loading.setAttribute('role', 'status'); loading.textContent = card.dataset.loading;
        card.append(loading); card.setAttribute('aria-busy', 'true');
        try {
            var wait = new Promise(function (done) { setTimeout(done, 500); }); // long enough to be seen
            var response = await fetch(link.href, { signal: request.signal, credentials: 'same-origin' });
            var fresh = response.ok && new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('releases');
            if (!fresh) throw new Error('no data');
            // Covers load before the rows appear, but a slow image never holds the table back for long.
            await Promise.race([Promise.all([...fresh.querySelectorAll('img')].map(function (img) {
                var copy = new Image(); copy.src = img.getAttribute('src');
                return copy.decode().catch(function () {});
            })), new Promise(function (done) { setTimeout(done, 4000); })]);
            await wait;
            if (request !== releaseRequest) return;
            card.replaceWith(fresh);
            history.replaceState(null, '', link.href);
            fresh.querySelector('.ov-tabs a[aria-current]')?.focus({ preventScroll: true });
        } catch (error) {
            if (error.name !== 'AbortError') location.assign(link.href);
        }
    });

    document.querySelectorAll('.announcement-link').forEach(function (link) {
        link.addEventListener('click', function () {
            document.getElementById('modal-announcement-title').textContent = this.dataset.title;
            document.getElementById('modal-announcement-content').textContent = this.dataset.content;
        });
    });
});
</script>
@endpush
