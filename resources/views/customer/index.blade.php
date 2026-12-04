@extends('layouts.app')

@section('title', 'Overview')

@php
    $number = fn ($value) => number_format($value, 0, ',', '.');
    $placeholder = URL::asset('build/images/album-placeholder.webp');
    // The same names and colours as the release list.
    $statuses = config('release-status');
    $states = collect($statuses)->except('draft')->map(fn ($status) => [__($status[0]), $status[1]])->all();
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

    <section class="ov-kpis{{ count($cards) === 3 ? ' four' : '' }}" aria-label="{{ $platform ? __('Platform summary') : __('Your summary') }}">
        @foreach ($cards as $card)
            <article class="ov-card ov-kpi">
                <span class="ov-icon {{ $card['tone'] }} material-icons-outlined" aria-hidden="true">{{ $card['icon'] }}</span>
                <div>
                    <h2>{{ $card['label'] }}</h2>
                    <strong>{{ !empty($card['money']) ? 'Rp' : '' }}{{ $number($card['value']) }}</strong>
                    @if ($range['from'])
                        <small>{{ $range['label'] }}</small>
                    @elseif (array_key_exists('added', $card))
                        <small class="{{ $card['added'] ? 'up' : '' }}">+{{ $number($card['added']) }} {{ __('(last 7 days)') }}</small>
                    @elseif ($card['change'] !== null)
                        <small class="{{ $card['change'] >= 0 ? 'up' : 'down' }}">{{ $card['change'] >= 0 ? '↑ +' : '↓ ' }}{{ number_format($card['change'], 1, ',', '.') }}% {{ __('vs previous month') }}</small>
                    @else
                        <small>{{ __('No comparison yet') }}</small>
                    @endif
                </div>
            </article>
        @endforeach
        <details class="ov-card ov-kpi ov-range">
            <summary>
                <span class="ov-icon pink material-icons-outlined" aria-hidden="true">date_range</span>
                <div>
                    <h2>{{ __('Month range') }}</h2>
                    <strong>{{ $range['label'] }}</strong>
                    <small>{{ __('Click to choose months') }}</small>
                </div>
            </summary>
            <form method="get" action="{{ url()->current() }}">
                <label>{{ __('From month') }}<input type="month" name="from" value="{{ $range['from'] }}" required></label>
                <label>{{ __('To month') }}<input type="month" name="to" value="{{ $range['to'] }}" required></label>
                <button type="submit">{{ __('Apply') }}</button>
                <a class="ov-link" href="{{ url()->current() }}?range=all" @if ($range['all']) aria-current="true" @endif>{{ __('All time') }}</a>
                @if ($range['from'] || $range['all'])<a class="ov-link" href="{{ url()->current() }}">{{ __('Last 6 months') }}</a>@endif
            </form>
        </details>
    </section>

    <div class="ov-grid">
        <div class="ov-main">
            <section class="ov-card ov-wave">
                <div class="ov-head">
                    <div class="ov-name"><span class="material-icons-outlined" aria-hidden="true">bar_chart</span><div><h2>{{ __('Streams & Royalty Performance') }}</h2><p>{{ __('Monthly streaming and royalty trend') }}</p></div></div>
                    <div class="ov-tabs" role="group" aria-label="{{ __('Chart data') }}">
                        @if ($money)
                        <button type="button" data-chart="streams" aria-pressed="true">{{ __('Streams') }}</button>
                        @endif
                        <button type="button" data-chart="tracks" aria-pressed="{{ $money ? 'false' : 'true' }}">{{ __('Track') }}</button>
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
                            @foreach (['all' => 'All Releases'] + array_map(fn ($status) => $status[0], \Illuminate\Support\Arr::except($states, ['revision', 'rejected'])) as $key => $label)
                                @continue($releasedOnly && !in_array($key, ['all', 'released']))
                                <a href="{{ route($platform ? 'admin.home' : 'home', array_filter(['releases' => $key === 'all' ? null : $key, 'from' => $range['from'], 'to' => $range['to'], 'range' => $range['all'] ? 'all' : null])) }}#releases" @if($filter === $key) aria-current="true" @endif>{{ __($label) }}</a>
                            @endforeach
                        </nav>
                    </div>
                    @if ($recentReleases->isEmpty())
                        <p class="ov-empty">{{ __('No releases yet.') }}</p>
                    @else
                        <div class="table-responsive">
                            <table class="table ov-table align-middle mb-0">
                                <thead><tr><th>#</th><th>{{ __('Release title') }}</th><th>{{ __('Artist') }}</th><th>{{ __('Type') }}</th><th>{{ __('Submitted') }}</th><th>{{ __('Status') }}</th><th><span class="visually-hidden">{{ __('Open') }}</span></th></tr></thead>
                                <tbody>
                                    @foreach ($recentReleases as $release)
                                        @php
                                            $artists = collect((array) $release->primaryartists)->map(fn ($a) => is_object($a) ? ($a->name ?? null) : (is_string($a) ? $a : null))->filter()->implode(', ');
                                            $state = array_key_exists($release->status, $statuses) ? $release->status : 'draft';
                                        @endphp
                                        <tr>
                                            <td>{{ $loop->iteration }}</td>
                                            <td><span class="ov-title"><img src="{{ $release->thumbnail_url ?: $placeholder }}" alt="" width="38" height="38" onerror="this.onerror=null;this.src='{{ $placeholder }}';"><strong>{{ $release->title ?: '-' }}</strong></span></td>
                                            <td>{{ $artists ?: '-' }}</td>
                                            <td>{{ ucfirst($release->type) }}</td>
                                            <td>{{ $release->created_at?->translatedFormat('d M Y, H:i') }}</td>
                                            <td><span class="ov-status {{ $state }}">{{ __($statuses[$state][0]) }}</span></td>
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
                            <thead><tr><th>#</th><th>{{ __('Song') }}</th><th class="text-end">{{ __('Streams') }}</th><th class="text-end">{{ __('Royalty (Rp)') }}</th></tr></thead>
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
                <section class="ov-card ov-wave">
                    <div class="ov-head"><div class="ov-name"><span class="material-icons-outlined" aria-hidden="true">layers</span><div><h2>{{ __('Distribution Status') }}</h2><p>{{ __('Distribution progress of all releases') }}</p></div></div></div>
                    @php
                        // A donut with thickness: side layers are drawn first (back to front), then every top face.
                        $total = $distribution->sum();
                        $angle = -M_PI / 2;
                        $slices = [];
                        $point = fn ($a, $r) => round(100 + $r * cos($a), 3).' '.round(100 + $r * sin($a), 3);
                        foreach ($states as $key => [$label, $color]) {
                            if (!$total || !$distribution[$key]) continue;
                            $sweep = $distribution[$key] / $total * 2 * M_PI;
                            [$end, $middle] = [$angle + $sweep, $angle + $sweep / 2];
                            $stop = $angle + min($sweep, 2 * M_PI - .001); // a full ring needs two different end points
                            $large = $sweep > M_PI ? 1 : 0;
                            $percent = number_format($distribution[$key] / $total * 100, 1, ',', '.').'%';
                            $slices[$key] = [
                                'path' => 'M'.$point($angle, 94).'A94 94 0 '.$large.' 1 '.$point($stop, 94).'L'.$point($stop, 58).'A58 58 0 '.$large.' 0 '.$point($angle, 58).'Z',
                                'x' => round(cos($middle) * 6, 2), 'y' => round(sin($middle) * 6 - 3, 2), 'depth' => sin($middle),
                                'color' => $color, 'side' => $statuses[$key][2],
                                'at' => $point($middle, 76), // where its box and percentage sit
                                'percent' => $sweep >= .5 ? $percent : null,
                                'text' => $label.': '.$number($distribution[$key]).' ('.$percent.')',
                            ];
                            $angle = $end;
                        }
                        $backToFront = collect($slices)->sortBy('depth');
                    @endphp
                    <div class="ov-pie">
                        @if ($slices)
                            <svg viewBox="-6 -8 212 224" role="group" aria-label="{{ __('Distribution Status') }}">
                                <defs>
                                    {{-- A rounded tube: soft shade at both rims, light running along the middle of the ring. --}}
                                    <radialGradient id="ov-round" cx="100" cy="100" r="94" gradientUnits="userSpaceOnUse"><stop offset=".62" stop-color="#000" stop-opacity=".12"/><stop offset=".70" stop-color="#fff" stop-opacity=".16"/><stop offset=".82" stop-color="#fff" stop-opacity=".24"/><stop offset=".94" stop-color="#fff" stop-opacity=".04"/><stop offset="1" stop-color="#000" stop-opacity=".14"/></radialGradient>
                                    <linearGradient id="ov-gloss" x1="30" y1="0" x2="130" y2="200" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fff" stop-opacity=".38"/><stop offset=".45" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#fff" stop-opacity=".08"/></linearGradient>
                                </defs>
                                @foreach ($backToFront as $key => $slice)
                                    <g class="ov-slice" data-slice="{{ $key }}" style="--x:{{ $slice['x'] }}px;--y:{{ $slice['y'] }}px" aria-hidden="true">
                                        @for ($depth = 6; $depth > 0; $depth -= 1)
                                            <path d="{{ $slice['path'] }}" fill="{{ $slice['side'] }}" transform="translate(0 {{ $depth }})"/>
                                        @endfor
                                    </g>
                                @endforeach
                                @foreach ($backToFront as $key => $slice)
                                    <g class="ov-slice" data-slice="{{ $key }}" data-at="{{ $slice['at'] }}" style="--x:{{ $slice['x'] }}px;--y:{{ $slice['y'] }}px">
                                        <path class="ov-top-face" d="{{ $slice['path'] }}" fill="{{ $slice['color'] }}" tabindex="0" role="img" aria-label="{{ $slice['text'] }}"/>
                                        <path d="{{ $slice['path'] }}" fill="url(#ov-round)" pointer-events="none"/>
                                        <path d="{{ $slice['path'] }}" fill="url(#ov-gloss)" pointer-events="none"/>
                                        @if ($slice['percent'])
                                            @php [$px, $py] = explode(' ', $slice['at']); @endphp
                                            <text class="ov-percent {{ in_array($key, ['pending', 'revision']) ? 'dark' : '' }}" x="{{ $px }}" y="{{ $py + 4 }}" aria-hidden="true">{{ $slice['percent'] }}</text>
                                        @endif
                                    </g>
                                @endforeach
                                <circle class="ov-hole" cx="100" cy="100" r="58.5"/>
                                <text class="ov-note" x="100" y="84" aria-hidden="true">♫</text>
                                <text class="ov-total" x="100" y="110">{{ $number($total) }}</text>
                                <text class="ov-total-label" x="100" y="128">{{ __('Total Releases') }}</text>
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
.ov-banner { position:relative; overflow:hidden; min-height:128px; padding:18px 22px; border-radius:18px; color:#fff; background:linear-gradient(90deg,#ed3024 0%,#ed3024 45%,#ff9629 160%); }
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
.ov-announcement > .material-icons-outlined { color:#ff9629; }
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
/* The month range card opens its form below itself. */
.ov-kpis > .ov-range { display:block; position:relative; }
.ov-range summary { display:flex; align-items:center; gap:inherit; column-gap:10px; list-style:none; cursor:pointer; } .ov-range summary::-webkit-details-marker { display:none; }
.ov-range summary > div { flex:1; min-width:0; container-type:inline-size; }
html[data-bs-theme] body.sf-app .ov .ov-range strong { font-size:clamp(12px,8.5cqi,18px); white-space:normal; }
.ov-range form { position:absolute; z-index:20; top:calc(100% + 6px); right:0; display:grid; gap:10px; width:230px; max-width:80vw; padding:14px; border:1px solid var(--ref-line); border-radius:14px; background:var(--ref-card); box-shadow:0 14px 30px rgba(0,0,0,.28); }
.ov-range label { display:grid; gap:4px; margin:0; font-size:12px; font-weight:700; }
.ov-range input { min-height:40px; padding:6px 10px; border:1px solid var(--ref-line); border-radius:10px; background:var(--ref-bg); color:var(--ref-text); }
html[data-bs-theme="dark"] .ov-range input { color-scheme:dark; }
.ov-range form a { min-height:32px; display:flex; align-items:center; justify-content:center; }
.ov-range button { min-height:40px; border:0; border-radius:10px; background:#d62a1f; color:#fff; font-weight:700; }
.ov-icon { display:grid !important; place-items:center; flex:0 0 46px; width:46px; height:46px; border-radius:12px; color:#fff !important; font-size:24px !important; }
.ov-icon.orange { background:#ed3024; } .ov-icon.pink { background:#db2777; } .ov-icon.violet { background:#7c3aed; } .ov-icon.green { background:#16a34a; } .ov-icon.amber { background:#d97706; } .ov-icon.blue { background:#2563eb; }
.ov-grid { display:grid; grid-template-columns:minmax(0,2fr) minmax(0,1fr); gap:16px; align-items:start; }
.ov-main, .ov-side { display:grid; grid-template-columns:minmax(0,1fr); gap:16px; min-width:0; }
/* Rounded glossy columns, each with its figure in a bubble. Many or long figures scroll inside the card. */
.ov-bars { display:grid; grid-template-columns:auto minmax(0,1fr); column-gap:10px; padding-top:6px; }
.ov-axis { position:relative; height:260px; margin-top:44px; min-width:34px; font-size:11px; }
.ov-axis span { position:absolute; right:0; transform:translateY(50%); white-space:nowrap; }
.ov-axis span:first-child { position:static; visibility:hidden; transform:none; display:block; height:0; }
.ov-scroll { overflow-x:auto; overflow-y:hidden; padding-bottom:4px; }
.ov-plot { position:relative; display:flex; align-items:flex-end; height:260px; margin-top:44px; border-bottom:1px solid var(--ref-line); }
.ov-plot > hr { position:absolute; left:0; right:0; margin:0; border:0; border-top:1px dashed var(--ref-line); opacity:.9; }
.ov-column { position:relative; flex:1; display:flex; justify-content:center; align-items:flex-end; height:100%; min-width:0; }
.ov-bar { position:relative; width:min(64px,68%); min-height:6px; border-radius:12px 12px 6px 6px; background:linear-gradient(180deg,var(--c) 0%,var(--c) 45%,var(--c2) 100%); box-shadow:inset 0 2px 1px rgba(255,255,255,.55), inset 3px 0 6px rgba(255,255,255,.22), inset -5px -4px 10px rgba(0,0,0,.16), 0 10px 16px -4px var(--glow); cursor:pointer; outline:none; transition:transform .18s ease-out; }
/* The soft wave across the lower half. */
.ov-bar::after { content:''; position:absolute; inset:0; border-radius:inherit; background:rgba(255,255,255,.16); -webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100' preserveAspectRatio='none'%3E%3Cpath d='M0 62C22 74 38 54 58 50S88 40 100 38V100H0Z'/%3E%3C/svg%3E") 0 0 / 100% 100%; mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100' preserveAspectRatio='none'%3E%3Cpath d='M0 62C22 74 38 54 58 50S88 40 100 38V100H0Z'/%3E%3C/svg%3E") 0 0 / 100% 100%; }
.ov-value { position:absolute; left:50%; bottom:calc(100% + 11px); transform:translateX(-50%); padding:5px 9px; border-radius:10px; background:var(--tag); color:#fff; font-size:12px; font-weight:800; line-height:1.3; white-space:nowrap; box-shadow:0 6px 12px -3px var(--glow); }
.ov-value::after { content:''; position:absolute; top:100%; left:50%; margin-left:-5px; border:5px solid transparent; border-top-color:var(--tag); border-bottom:0; }
html[data-bs-theme] body.sf-app .ov .ov-bars span.ov-value { color:#fff !important; -webkit-text-fill-color:#fff; }
.ov-bar:hover, .ov-bar:focus-visible { transform:translateY(-7px); filter:brightness(1.07); }
.ov-bar:focus-visible { outline:2px solid var(--ref-text); outline-offset:2px; }
.ov-bar[data-empty] { min-height:2px; box-shadow:none; }
html[data-bs-theme="dark"] .ov-bar { box-shadow:inset 0 2px 1px rgba(255,255,255,.45), inset -5px -4px 10px rgba(0,0,0,.2), 0 0 14px rgba(255,255,255,.18); }
.ov-months { display:flex; padding-top:8px; font-size:11px; font-weight:600; } .ov-months span { flex:1; text-align:center; min-width:0; }
@media (max-width:575px) { .ov-bars { column-gap:6px; } .ov-axis, .ov-months { font-size:9px; } .ov-value { font-size:10px; padding:4px 6px; } }
@media (prefers-reduced-motion:reduce) { .ov-bar { transition:none; } }
.ov-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; margin-bottom:12px; }
/* The light theme tints anything with "head" in its class; this row is not a table header. */
html[data-bs-theme] body.sf-app .ov .ov-card div.ov-head.ov-head.ov-head.ov-head.ov-head { background:transparent !important; border:0 !important; }
.ov-head h2 { margin:0; font-size:17px; font-weight:800; }
.ov-name { display:flex; align-items:center; gap:12px; min-width:0; }
.ov-name > .material-icons-outlined { display:grid; place-items:center; flex:0 0 44px; height:44px; border-radius:12px; border:1px solid var(--ref-line); box-shadow:0 6px 14px rgba(255,150,41,.2); color:#ff9629 !important; font-size:25px; }
.ov-name p { margin:2px 0 0; font-size:12px; color:var(--sf-muted); }
.ov-wave { position:relative; overflow:hidden; isolation:isolate; }
.ov-wave::after { content:''; position:absolute; left:0; right:0; bottom:0; height:90px; z-index:-1; pointer-events:none; background:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 400 90' preserveAspectRatio='none'%3E%3Cpath fill='%23ff9629' fill-opacity='.09' d='M0 90C90 88 150 80 220 50S330 8 400 30V90Z'/%3E%3C/svg%3E") 0 0 / 100% 100%; }
.ov-tabs { display:flex; flex-wrap:wrap; gap:4px; padding:4px; border-radius:99px; background:var(--ref-bg); }
.ov-tabs > * { min-height:32px; display:inline-flex; align-items:center; padding:0 14px; border:0; border-radius:99px; background:none; color:var(--ref-text) !important; font-size:12px; font-weight:700; }
html[data-bs-theme] body.sf-app .ov-tabs > :is([aria-pressed="true"], [aria-current="true"]) { background:#d62a1f !important; color:#fff !important; }
/* Keeps the hidden column label inside the scroll area; otherwise it widens the whole page on phones. */
.ov .table-responsive { position:relative; }
.ov-table { --bs-table-bg:transparent; --bs-table-color:var(--ref-text); font-size:13px; }
.ov-table :is(th, td) { white-space:nowrap; padding-inline:7px; }
.ov-table td:is(:nth-child(2), :nth-child(3)) { white-space:normal; min-width:120px; overflow-wrap:anywhere; }
.ov-title { display:flex; align-items:center; gap:10px; } .ov-title img { border-radius:8px; object-fit:cover; }
.ov-status { display:inline-block; padding:5px 12px; border-radius:8px; font-size:11px; font-weight:700; white-space:nowrap; }
{{-- Higher specificity than the light theme, which otherwise paints these white. --}}
@foreach (config('release-status') as $key => [$label, $color])
html[data-bs-theme] body.sf-app .ov .ov-table span.ov-status.{{ $key }} { background:{{ $color }} !important; border:0 !important; color:{{ in_array($key, ['pending', 'revision']) ? '#1f1300' : '#fff' }} !important; -webkit-text-fill-color:currentColor; }
@endforeach
html[data-bs-theme] body.sf-app .ov .ov-tabs > a[href]:not([aria-current="true"]):not(.btn):not(.nav-link):not([class*="button"]):not([class*="badge"]) { color:var(--ref-text) !important; -webkit-text-fill-color:var(--ref-text); }
.ov-open { display:grid; place-items:center; width:36px; height:36px; color:var(--ref-text) !important; }
.ov-link { border:0; background:none; padding:0; color:#ed3024 !important; font-size:13px; font-weight:700; }
.ov-more { margin:12px 0 0; text-align:right; }
.ov-loading { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:12px; min-height:320px; color:var(--sf-muted); font-size:13px; }
.ov-loading::before { content:''; width:38px; height:38px; border:4px solid var(--ref-line); border-top-color:#ff9629; border-radius:50%; animation:ov-spin .8s linear infinite; }
@keyframes ov-spin { to { transform:rotate(360deg); } }
@media (prefers-reduced-motion:reduce) { .ov-loading::before { animation-duration:2.4s; } }
.ov-empty { margin:0; padding:24px 0; text-align:center; color:var(--sf-muted); list-style:none; justify-content:center; }
.ov-pie svg { display:block; width:min(100%,270px); height:auto; margin:6px auto 14px; overflow:visible; filter:drop-shadow(0 12px 14px rgba(15,23,42,.18)); }
/* On the dark theme the pie sits in a soft white light instead. */
html[data-bs-theme="dark"] .ov-pie svg { filter:drop-shadow(0 0 8px rgba(255,255,255,.35)) drop-shadow(0 8px 18px rgba(255,255,255,.18)); }
.ov-slice { transition:transform .18s ease-out; }
.ov-top-face { cursor:pointer; outline:none; }
/* Brighter than the badge colours so the ring reads as glossy; the legend dots match. */
.ov-top-face, .ov-pie li i { filter:brightness(1.12) saturate(1.2); }
.ov-slice > path:not([class]):not([pointer-events]) { filter:brightness(1.3); }
.ov-top-face:focus-visible { stroke:#fff; stroke-width:2.5; }
.ov-pie svg text { text-anchor:middle; font-weight:800; pointer-events:none; }
.ov-pie svg .ov-percent:not(.dark) { paint-order:stroke; stroke:rgba(0,0,0,.28); stroke-width:2px; }
.ov-percent { fill:#fff; font-size:12px; } .ov-percent.dark { fill:#1f1300; }
.ov-hole { fill:var(--ref-card); filter:drop-shadow(0 1px 4px rgba(15,23,42,.22)); }
.ov-note { fill:#ff9629; font-size:26px; } .ov-total { fill:var(--ref-text); font-size:25px; }
.ov-pie svg .ov-total-label { fill:var(--sf-muted); font-size:11px; font-weight:600; }
/* Pointing at a slice, or at its name below, lifts the whole piece with its thickness. */
.ov-pie:has([data-slice="pending"]:hover) .ov-slice[data-slice="pending"], .ov-pie:has([data-slice="pending"]:focus-within) .ov-slice[data-slice="pending"],
.ov-pie:has([data-slice="revision"]:hover) .ov-slice[data-slice="revision"], .ov-pie:has([data-slice="revision"]:focus-within) .ov-slice[data-slice="revision"],
.ov-pie:has([data-slice="review"]:hover) .ov-slice[data-slice="review"], .ov-pie:has([data-slice="review"]:focus-within) .ov-slice[data-slice="review"],
.ov-pie:has([data-slice="uploading"]:hover) .ov-slice[data-slice="uploading"], .ov-pie:has([data-slice="uploading"]:focus-within) .ov-slice[data-slice="uploading"],
.ov-pie:has([data-slice="rejected"]:hover) .ov-slice[data-slice="rejected"], .ov-pie:has([data-slice="rejected"]:focus-within) .ov-slice[data-slice="rejected"],
.ov-pie:has([data-slice="released"]:hover) .ov-slice[data-slice="released"], .ov-pie:has([data-slice="released"]:focus-within) .ov-slice[data-slice="released"] { transform:translate(var(--x), var(--y)); }
.ov-pie { position:relative; }
.ov-tip { position:absolute; z-index:5; display:grid; grid-template-columns:10px auto; column-gap:8px; align-items:center; padding:9px 14px; border:1px solid var(--ref-line); border-radius:12px; background:var(--ref-card); color:var(--ref-text); box-shadow:0 10px 24px rgba(0,0,0,.35); font-size:12px; line-height:1.4; white-space:nowrap; pointer-events:none; }
.ov-tip[hidden] { display:none; }
.ov-tip i { width:10px; height:10px; border-radius:50%; }
.ov-tip strong { grid-column:2; font-size:18px; font-weight:800; } .ov-tip small { grid-column:2; color:var(--sf-muted); font-size:11px; }
.ov-bars .ov-tip strong, .ov-bars .ov-tip small { grid-column:1; }
.ov-pie ul { margin:0; padding:0; list-style:none; font-size:13px; }
.ov-pie li { display:grid; grid-template-columns:12px minmax(0,1fr) auto 62px; align-items:center; gap:10px; padding:7px 8px; border-radius:8px; border-top:1px solid var(--ref-line); }
.ov-pie li:first-child { border-top:0; }
.ov-pie li:hover { background:var(--ref-bg); }
.ov-pie li i { width:12px; height:12px; border-radius:50%; box-shadow:inset 0 1px 1px rgba(255,255,255,.5); } .ov-pie li span { padding:3px 8px; border-radius:99px; background:var(--ref-bg); font-size:12px; text-align:center; }
@media (prefers-reduced-motion:reduce) { .ov-slice { transition:none; } }
.ov-actions { display:grid; grid-auto-flow:column; grid-auto-columns:minmax(0,1fr); gap:8px; }
.ov-actions a { display:grid; justify-items:center; align-content:center; gap:5px; min-height:68px; padding:8px 4px; border:1px solid var(--ref-line); border-radius:12px; color:var(--ref-text) !important; font-size:11px; line-height:1.3; font-weight:700; text-align:center; text-decoration:none; overflow-wrap:anywhere; } .ov-actions .material-icons-outlined { font-size:20px; }
.ov-actions a:hover { border-color:#ff9629; } 
/* The light theme recolours every plain link, so this has to be more specific than that rule. */
html[data-bs-theme] body.sf-app .ov .ov-actions a.primary[href]:not(.btn):not(.nav-link):not([class*="button"]):not([class*="badge"]),
html[data-bs-theme] body.sf-app .ov .ov-actions a.primary[href] span:not([data-sf]) { border-color:#d62a1f; background:#d62a1f !important; color:#fff !important; -webkit-text-fill-color:#fff; }
.ov-feed { margin:0; padding:0; list-style:none; }
.ov-feed li { display:flex; align-items:center; gap:12px; padding:10px 0; border-top:1px solid var(--ref-line); font-size:13px; } .ov-feed li:first-child { border-top:0; }
.ov-feed .ov-icon { flex-basis:36px; width:36px; height:36px; font-size:19px !important; }
.ov-feed a { color:var(--ref-text) !important; font-weight:700; } .ov-feed small { display:block; color:var(--sf-muted) !important; }
.ov a:focus-visible, .ov button:focus-visible { outline:2px solid #ff9629; outline-offset:2px; }
/* The light theme repaints plain links and anything with "card" in its class; these are more specific. */
html[data-bs-theme] body.sf-app .ov .ov-tabs > a[href][aria-current="true"]:not(.btn):not(.nav-link):not([class*="button"]):not([class*="badge"]) { background:#d62a1f !important; color:#fff !important; -webkit-text-fill-color:#fff; }
html[data-bs-theme="light"] body.sf-app .ov .ov-link[class] { color:#c9261b !important; -webkit-text-fill-color:#c9261b; }
html[data-bs-theme="light"] body.sf-app .ov-announcement > .material-icons-outlined { color:#c9261b !important; }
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
    // top, bottom, bubble (dark enough for white text), glow
    var colors = {
        streams: ['#ff6a14', '#ff9629', '#c9480a', 'rgba(255,122,30,.45)'],
        tracks: ['#7c3aed', '#a78bfa', '#6d28d9', 'rgba(139,92,246,.45)'],
        releases: ['#16a34a', '#4ade80', '#15803d', 'rgba(34,197,94,.45)'],
        revenue: ['#0284c7', '#38bdf8', '#0369a1', 'rgba(56,189,248,.45)']
    };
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
        var axis = el('div', 'ov-axis'), plot = el('div', 'ov-plot'), months = el('div', 'ov-months');
        var scroll = el('div', 'ov-scroll'), track = el('div');
        // Room for the longest figure in every column, so bubbles never overlap.
        track.style.minWidth = values.length * (Math.max.apply(null, values.map(function (v) { return full(v).length; })) * 7 + 20) + 'px';
        axis.append(el('span', '', full(top)));
        for (var i = 0; i <= 4; i++) {
            var mark = el('span', '', full(step * i)), line = el('hr');
            mark.style.bottom = line.style.bottom = (i * 25) + '%';
            axis.append(mark);
            if (i) plot.append(line);
        }
        values.forEach(function (value, index) {
            var column = el('div', 'ov-column'), bar = el('div', 'ov-bar');
            ['--c', '--c2', '--tag', '--glow'].forEach(function (name, i) { column.style.setProperty(name, colors[kind][i]); });
            bar.style.height = (value / top * 100) + '%';
            if (!value) bar.dataset.empty = '';
            bar.tabIndex = 0;
            bar.setAttribute('role', 'img');
            bar.setAttribute('aria-label', chart.labels[index] + ': ' + full(value) + ' ' + chart.names[kind]);
            var tag = el('span', 'ov-value', full(value));
            tag.setAttribute('aria-hidden', 'true');
            bar.append(tag);
            column.append(bar); plot.append(column);
            months.append(el('span', '', chart.labels[index]));
        });
        track.append(plot, months);
        scroll.append(track);
        holder.replaceChildren(axis, scroll);
        scroll.scrollLeft = scroll.scrollWidth; // the newest month is in view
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
