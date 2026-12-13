@php
    $canDownload = $canDownload ?? true;
    $dash = '—';
    $formatDuration = function ($seconds) {
        $seconds = (int) $seconds;

        return $seconds <= 0 ? '—' : floor($seconds / 60) . ':' . str_pad($seconds % 60, 2, '0', STR_PAD_LEFT);
    };
    $date = fn ($value) => $value ? \Carbon\Carbon::parse($value)->isoFormat('LL') : '—';
    $link = fn ($url) => $url && ! str_starts_with($url, 'https://') ? 'https://' . ltrim($url, '/') : $url;
    // Artists are stored as plain strings on old rows and as objects on new ones.
    $people = fn ($list) => collect($list ?? [])->map(fn ($artist) => is_string($artist) ? (object) ['name' => $artist] : (object) $artist);
    $names = fn ($list) => $people($list)->pluck('name')->filter()->unique()->implode(', ');
    $roles = function ($sheet) {
        // v2: the split sheet is the roster of record, not the track's own JSON.
        $label = fn ($role) => \App\Enums\SongwriterRole::tryFrom($role ?? '')?->label() ?? '—';

        return collect($sheet?->members ?? [])->flatMap(fn ($member) => collect($member->role === 'author_composer' ? ['author', 'composer'] : [$member->role])
            ->map(fn ($role) => $member->name . ' (' . $label($role) . ')'));
    };
    $sheetOf = fn ($track) => $track->split_sheet_id ? ($splitSheets[$track->split_sheet_id] ?? null) : null;

    $tracks = $release->tracks;
    $artist = $names($release->primaryartists);
    $cover = $release->cover_url ?: URL::asset('build/images/album-placeholder.webp');

    $columns = [
        array_filter([
            [__('Planned Release Date'), $date($release->releaseon)],
            $release->released ? [__('Original Released Date'), $date($release->releaseddate)] : null,
            $release->tiktok_ytmusic_rerelease_date ? [__('TikTok & YouTube Music Pre-Release Date'), $date($release->tiktok_ytmusic_rerelease_date)] : null,
            [__('Version'), $release->versionname],
            [__('Genre'), $release->genrename],
            [__('Subgenre'), $release->subgenrename],
        ]),
        [
            [__('Title Language'), $release->titlelangname],
            ['UPC', $release->upc],
            [__('Record Label'), $release->recordlabel],
        ],
    ];
@endphp

<div class="sfrd pb-5">
    <section class="sfrd-panel sfrd-hero">
        <div class="sfrd-cover">
            <img src="{{ $cover }}" loading="lazy" alt="{{ __('Album Cover') }}"
                onerror="this.onerror=null;this.src='/build/images/album-placeholder.webp';">
            @if($canDownload && $release->cover_url)
                <a class="sfrd-btn is-primary" href="{{ $release->cover_url }}" download="release-{{ $release->id }}-cover"><i class="material-icons-outlined" aria-hidden="true">download</i>{{ __('Album Cover') }}</a>
            @elseif($canDownload)
                <button type="button" class="sfrd-btn is-primary" disabled><i class="material-icons-outlined" aria-hidden="true">download</i>{{ __('Album Cover') }}</button>
            @endif
            @if($release->ipl_url)
                <a class="sfrd-btn" href="{{ $release->ipl_url }}" target="_blank" rel="noopener"><i class="material-icons-outlined" aria-hidden="true">description</i>{{ __('IPL') }}</a>
            @endif
        </div>
        <div class="sfrd-main">
            <h2>{{ $release->title }}</h2>
            <div class="sfrd-artist">{{ $artist ?: $dash }}</div>
            <div class="sfrd-chips">
                @include('components.badge-release', ['status' => $release->status])
                <span class="sfrd-chip">{{ ucfirst($release->type) }}</span>
            </div>
            <div class="sfrd-facts">
                @foreach($columns as $rows)
                    <dl class="sfrd-rows">
                        @foreach($rows as [$label, $value])
                            <div>
                                <dt>{{ $label }}</dt>
                                <dd>{{ $value ?: $dash }}
                                    @if($label === 'UPC' && $value)
                                        <button type="button" class="sfrd-copy" data-copy="{{ $value }}" title="{{ __('Copy') }}" aria-label="{{ __('Copy') }} UPC"><i class="material-icons-outlined">content_copy</i></button>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                        @if($loop->last)
                            <div>
                                <dt>{{ __('Primary Artists') }}</dt>
                                <dd>@include('v2.releases.partials.artists', ['list' => $people($release->primaryartists)])</dd>
                            </div>
                        @endif
                    </dl>
                @endforeach
            </div>
        </div>
    </section>

    @if($release->reason && $release->status == 'rejected')
        <div class="alert alert-danger">
            <h6 class="mb-0 text-danger">{{ __('Rejection Reason') }}</h6>
            <div>{{ $release->reason }}</div>
            @if($release->previous_rejected_status)
                <div class="mt-3">
                    {{-- i18n: split around the status badge --}}
                    {{ __('Previous Status:') }} @include('components.badge-release', ['status' => $release->previous_rejected_status])
                </div>
            @endif
        </div>
    @endif

    @forelse($tracks as $index => $track)
        @php $sheet = $sheetOf($track); @endphp
        <details class="sfrd-panel sfrd-track" name="sfrd-track" @if($loop->first) open @endif>
            <summary>
                <span class="sfrd-no">{{ $index + 1 }}</span>
                <span class="sfrd-name"><strong>{{ $track->title }}</strong><small>{{ $names($track->primaryartists) ?: $artist }}</small></span>
                <small class="sfrd-time">{{ $formatDuration($track->duration) }}</small>
                <i class="material-icons-outlined sfrd-caret" aria-hidden="true">expand_more</i>
            </summary>
            <div class="sfrd-body">
                @if($canDownload)
                    <div class="sfrd-audio">
                        @foreach([
                            [$track->full_exists, __('Full Track'), $track->full_name, $track->full_url, (bool) $track->full_file?->identifier, ''],
                            [$track->trimmed_exists, __('Trimmed Track'), $track->trimmed_name, $track->trimmed_url, (bool) $track->trimmed_file?->identifier, '-trimmed'],
                        ] as [$exists, $label, $file, $url, $playable, $suffix])
                            <div class="sfrd-player">
                                <div class="sfrd-player-top">
                                    <div><strong>{{ $label }}</strong><small>{{ $exists ? $file : __('No audio file yet.') }}</small></div>
                                    @if($exists)
                                        <a class="sfrd-btn" href="{{ $url }}" download="release-{{ $release->id }}-track-{{ $track->id }}{{ $suffix }}"><i class="material-icons-outlined" aria-hidden="true">download</i>{{ __('Download') }}</a>
                                    @else
                                        <button type="button" class="sfrd-btn" disabled><i class="material-icons-outlined" aria-hidden="true">download</i>{{ __('Download') }}</button>
                                    @endif
                                </div>
                                @if($exists && $playable)
                                    <audio preload="none" controls src="{{ $url }}" title="{{ $file }}"></audio>
                                @else
                                    <audio controls aria-label="{{ $label }}"></audio>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="sfrd-box">
                    <h4>{{ __('Track Information') }}</h4>
                    <dl class="sfrd-rows">
                        @foreach(array_filter([
                            [__('Title'), $track->title],
                            [__('Title language'), $track->titlelangname],
                            [__('Version'), $track->versionname],
                            [__('Genre'), $track->genrename],
                            [__('Subgenre'), $track->subgenrename],
                            ['ISRC', $track->isrc],
                            [__('Instrumental'), $track->instrumental ? __('Yes') : __('No')],
                            $track->instrumental ? null : [__('Lyrics Language'), $track->lyriclangname],
                            $track->instrumental ? null : [__('Explicit content'), $track->explicitname],
                        ]) as [$label, $value])
                            <div><dt>{{ $label }}</dt><dd>{{ $value ?: $dash }}</dd></div>
                        @endforeach
                    </dl>
                </div>

                <div class="sfrd-box">
                    <h4>{{ __('Artists & Songwriters') }}</h4>
                    <dl class="sfrd-rows">
                        <div><dt>{{ __('Primary artists') }}</dt><dd>@include('v2.releases.partials.artists', ['list' => $people($track->primaryartists)])</dd></div>
                        <div><dt>{{ __('Featured artists') }}</dt><dd>@include('v2.releases.partials.artists', ['list' => $people($track->featuredartists)])</dd></div>
                        <div>
                            <dt>{{ __('Songwriter') }}</dt>
                            <dd>
                                @forelse($roles($sheet) as $line)<div>{{ $line }}</div>@empty {{ $sheet ? $dash : __('No split sheet yet.') }} @endforelse
                                @if($sheet)
                                    <small>{{ __('Split sheet :number', ['number' => $sheet->internal_number]) }} · {{ ucfirst($sheet->state) }}</small>
                                @endif
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="sfrd-box">
                    <h4>{{ __('Contributors & Production') }}</h4>
                    <dl class="sfrd-rows">
                        @foreach([__('Contributors') => $track->contributors_pretty, __('Production / Engineering') => $track->productions_pretty] as $label => $list)
                            <div>
                                <dt>{{ $label }}</dt>
                                <dd>@forelse($list as $person)<div>{{ $person->name }} ({{ $person->role }})</div>@empty {{ $dash }} @endforelse</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>

                <div class="text-end">
                    <button type="button" class="sfrd-btn" data-bs-toggle="collapse" data-bs-target="#lyrics-{{ $track->id }}" aria-expanded="false" aria-controls="lyrics-{{ $track->id }}" @disabled(empty($track->lyrics))>{{ __('Show/Hide Lyrics') }}</button>
                </div>
                <div class="collapse" id="lyrics-{{ $track->id }}"><pre class="sfrd-lyrics">{{ $track->lyrics }}</pre></div>
            </div>
        </details>
    @empty
        <section class="sfrd-panel text-center text-muted">{{ __('No tracks yet.') }}</section>
    @endforelse

        @php
            // action => [what happened, icon]
            $events = [
                'submit' => [__('The release was submitted by the user.'), 'send'],
                'adminReview' => [__('The release was reviewed by an administrator.'), 'shield'],
                'adminAcceptRevision' => [__('The revision was accepted by an administrator.'), 'shield'],
                'adminUpload' => [__('The release was uploaded by an administrator.'), 'upload'],
                'adminApprove' => [__('The release was approved by an administrator.'), 'shield'],
                'adminReject' => [__('The release was rejected by an administrator.'), 'cross'],
            ];
            $shapes = [
                'send' => '<path d="M21 3 10 14M21 3l-7 18-4-7-7-4z"/>',
                'shield' => '<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6z"/><path d="m9 12 2 2 4-4"/>',
                'upload' => '<path d="M12 16V4m-5 5 5-5 5 5M4 20h16"/>',
                'cross' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/>',
                'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
                'date' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M4 10h16M9 3v4m6-4v4"/>',
            ];
            $svg = fn ($name) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $shapes[$name] . '</svg>';
        @endphp
        <section class="sfrd-panel sfrh">
            <div class="sfrh-intro">
                <span class="sfrh-mark">{!! $svg('clock') !!}</span>
                <div>
                    <h3>{{ __('Release History') }}</h3>
                    <p>{{ __('Activity log of the release, from submission to review.') }}</p>
                </div>
                <svg class="sfrh-wave" viewBox="0 0 320 60" fill="none" stroke="#FF9629" stroke-linecap="round" aria-hidden="true">
                    <path d="M2 52C60 40 80 18 130 24s60 34 110 22 50-34 78-34" stroke-width="1.5"/>
                    <path d="M150 26v4m8-7v10m8-15v20m8-28v36m8-31v26m8-22v18m8-13v8m8-6v4" stroke-width="3"/>
                </svg>
            </div>
            @if($release->histories->isEmpty())
                <p class="text-muted mb-0">{{ __('No activity recorded yet.') }}</p>
            @endif
            <ol class="sfrh-list">
                @foreach($release->histories as $history)
                    @php [$about, $icon] = $events[$history->action] ?? [null, 'clock']; @endphp
                    <li class="is-{{ $history->type }} {{ $loop->first ? 'is-latest' : '' }}">
                        <span class="sfrh-dot" aria-hidden="true"></span>
                        <div class="sfrh-entry">
                            <span class="sfrh-icon">{!! $svg($icon) !!}</span>
                            <div class="sfrh-text">
                                <strong>{{ $history->message }}</strong>
                                @if($about)<small>{{ $about }}</small>@endif
                            </div>
                            @if($history->created_at)
                                <time datetime="{{ $history->created_at->toIso8601String() }}">
                                    {!! $svg('date') !!}<span>{{ $history->created_at->isoFormat('dddd, LL') }}</span><b>{{ $history->created_at->format('H:i') }}</b>
                                </time>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
</div>

@push('css')
    <link href="{{ asset('css/sf-release-detail.css') }}?v={{ filemtime(public_path('css/sf-release-detail.css')) }}" rel="stylesheet">
    <script>
        document.addEventListener('click', function (e) {
            var button = e.target.closest('[data-copy]');
            if (button && navigator.clipboard) navigator.clipboard.writeText(button.dataset.copy);
        });
        // One preview at a time.
        document.addEventListener('play', function (e) {
            document.querySelectorAll('.sfrd audio').forEach(function (a) { if (a !== e.target) a.pause(); });
        }, true);
    </script>
@endpush
