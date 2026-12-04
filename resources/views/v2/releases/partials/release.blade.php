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
    $totalDuration = $tracks->sum(fn ($track) => (int) $track->duration);
    $instrumental = $tracks->isEmpty() ? $dash : ($tracks->every(fn ($t) => $t->instrumental) ? __('Yes') : ($tracks->contains(fn ($t) => $t->instrumental) ? __('Partly') : __('No')));
    $explicit = $tracks->isEmpty() ? $dash : ($tracks->contains(fn ($t) => $t->explicit === 'explicit') ? 'Explicit' : 'Non-Explicit');
    $cover = $release->cover_url ?: URL::asset('build/images/album-placeholder.webp');

    $dates = array_filter([
        ['event', __('Planned Release Date'), $date($release->releaseon)],
        $release->released ? ['history', __('Original Released Date'), $date($release->releaseddate)] : null,
        $release->tiktok_ytmusic_rerelease_date ? ['schedule', __('TikTok & YouTube Music Pre-Release Date'), $date($release->tiktok_ytmusic_rerelease_date)] : null,
        ['graphic_eq', __('Total Duration'), $formatDuration($totalDuration)],
    ]);
    $facts = [
        ['music_note', __('Version'), $release->versionname],
        ['sell', __('Genre'), $release->genrename],
        ['layers', __('Subgenre'), $release->subgenrename],
        ['language', __('Title Language'), $release->titlelangname],
        ['business', __('Record Label'), $release->recordlabel],
    ];
    $info = [
        ['layers', __('Type'), ucfirst($release->type)],
        ['bar_chart', __('Number of Tracks'), $tracks->count()],
        ['qr_code', 'ISRC', $tracks->count() === 1 ? $tracks->first()->isrc : null],
        ['graphic_eq', __('Instrumental'), $instrumental],
        ['article', __('Explicit content'), $explicit],
    ];
    $extra = [
        ['person', __('Primary Artists'), $artist],
        ['group', __('Featured artists'), $names($tracks->flatMap(fn ($t) => $t->featuredartists))],
        ['edit', __('Songwriter'), $tracks->flatMap(fn ($t) => $roles($sheetOf($t)))->unique()->implode(', ')],
        ['settings', __('Production / Engineering'), $tracks->flatMap(fn ($t) => $t->productions_pretty)->map(fn ($p) => "{$p->name} ({$p->role})")->unique()->implode(', ')],
        ['tune', __('Contributors'), $tracks->flatMap(fn ($t) => $t->contributors_pretty)->map(fn ($c) => "{$c->name} ({$c->role})")->unique()->implode(', ')],
    ];
    $tabs = [
        'tracks' => ['queue_music', __('Tracklist') . ' (' . $tracks->count() . ')'],
        'info' => ['info', __('Track Information')],
        'credits' => ['group', __('Credits & Contributors')],
        'splits' => ['pie_chart', __('Split Sheet')],
        'docs' => ['description', __('Documents')],
    ];
@endphp

<div class="sfrd pb-5">
    <section class="sfrd-panel sfrd-hero">
        <div class="sfrd-cover">
            <img src="{{ $cover }}" loading="lazy" alt="{{ __('Album Cover') }}"
                onerror="this.onerror=null;this.src='/build/images/album-placeholder.webp';">
            @if($release->cover_url)
                <div class="sfrd-cover-tools">
                    @if($canDownload)
                        <a href="{{ $release->cover_url }}" download="release-{{ $release->id }}-cover" title="{{ __('Download') }}" aria-label="{{ __('Download') }}"><i class="material-icons-outlined">download</i></a>
                    @endif
                    <a href="{{ $release->cover_url }}" target="_blank" rel="noopener" title="{{ __('Open full size') }}" aria-label="{{ __('Open full size') }}"><i class="material-icons-outlined">open_in_full</i></a>
                </div>
            @endif
        </div>
        <div class="sfrd-main">
            <h2>{{ $release->title }}</h2>
            <div class="sfrd-artist"><span class="sfrd-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($artist, 0, 1)) ?: '♪' }}</span>{{ $artist ?: $dash }}</div>
            <div class="sfrd-chips">
                @include('components.badge-release', ['status' => $release->status])
                <span class="sfrd-chip">{{ ucfirst($release->type) }}</span>
                <span class="sfrd-upc">UPC: {{ $release->upc ?: $dash }}</span>
                @if($release->upc)
                    <button type="button" class="sfrd-copy" data-copy="{{ $release->upc }}" title="{{ __('Copy') }}" aria-label="{{ __('Copy') }} UPC"><i class="material-icons-outlined">content_copy</i></button>
                @endif
            </div>
            <div class="sfrd-facts">
                @foreach([$dates, $facts] as $column)
                    <dl>
                        @foreach($column as [$icon, $label, $value])
                            <div><i class="material-icons-outlined" aria-hidden="true">{{ $icon }}</i><dt>{{ $label }}</dt><dd>{{ $value ?: $dash }}</dd></div>
                        @endforeach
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

    <ul class="nav sfrd-tabs" role="tablist">
        @foreach($tabs as $key => [$icon, $label])
            <li role="presentation">
                <button type="button" role="tab" class="{{ $loop->first ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#sfrd-{{ $key }}" aria-controls="sfrd-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                    <i class="material-icons-outlined" aria-hidden="true">{{ $icon }}</i>{{ $label }}
                </button>
            </li>
        @endforeach
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="sfrd-tracks" role="tabpanel">
            <section class="sfrd-panel">
                <h3><i class="material-icons-outlined" aria-hidden="true">list</i>{{ __('Track List') }}</h3>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 sfrd-list">
                        <thead>
                            <tr><th>#</th><th>{{ __('Track Title') }}</th><th>{{ __('Duration') }}</th><th>{{ __('Lyrics Language') }}</th><th>{{ __('Explicit content') }}</th><th>{{ __('Preview') }}</th></tr>
                        </thead>
                        <tbody>
                            @forelse($tracks as $index => $track)
                                <tr>
                                    <td>{{ $index + 1 }}</td>
                                    <td class="fw-bold">{{ $track->title }}</td>
                                    <td>{{ $formatDuration($track->duration) }}</td>
                                    <td>{{ $track->instrumental ? $dash : ($track->lyriclangname ?: $dash) }}</td>
                                    <td>
                                        @if($track->instrumental)
                                            <span class="sfrd-chip">{{ __('Instrumental') }}</span>
                                        @else
                                            <span class="sfrd-chip {{ $track->explicit === 'explicit' ? 'is-explicit' : 'is-clean' }}">{{ $track->explicitname ?: $dash }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($canDownload && ($track->full_exists || $track->trimmed_exists))
                                            <div class="sfrd-play">
                                                @if($track->full_exists)
                                                    @if($track->full_file?->identifier)
                                                        <audio preload="none" controls src="{{ $track->full_url }}" title="{{ $track->full_name }}"></audio>
                                                    @endif
                                                    <a class="btn-download" href="{{ $track->full_url }}" download="release-{{ $release->id }}-track-{{ $track->id }}"><i class="material-icons-outlined">download</i>{{ __('Track') }}</a>
                                                @endif
                                                @if($track->trimmed_exists)
                                                    @if($track->trimmed_file?->identifier)
                                                        <audio preload="none" controls src="{{ $track->trimmed_url }}" title="{{ $track->trimmed_name }}"></audio>
                                                    @endif
                                                    <a class="btn-download" href="{{ $track->trimmed_url }}" download="release-{{ $release->id }}-track-{{ $track->id }}-trimmed"><i class="material-icons-outlined">download</i>{{ __('Trimmed') }}</a>
                                                @endif
                                            </div>
                                        @else
                                            {{ $dash }}
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">{{ __('No tracks yet.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            @foreach([['info', __('Release Information'), $info], ['person_add', __('Additional Information'), $extra]] as [$headIcon, $head, $cells])
                <section class="sfrd-panel">
                    <h3><i class="material-icons-outlined" aria-hidden="true">{{ $headIcon }}</i>{{ $head }}</h3>
                    <dl class="sfrd-grid">
                        @foreach($cells as [$icon, $label, $value])
                            <div><i class="material-icons-outlined" aria-hidden="true">{{ $icon }}</i><dt>{{ $label }}</dt><dd>{{ ($value === null || $value === '') ? $dash : $value }}</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endforeach
        </div>

        <div class="tab-pane fade" id="sfrd-info" role="tabpanel">
            @foreach($tracks as $index => $track)
                <section class="sfrd-panel">
                    <h3><span class="sfrd-no">{{ $index + 1 }}</span>{{ $track->title }}</h3>
                    <dl class="sfrd-grid">
                        @foreach(array_filter([
                            ['schedule', __('Duration'), $formatDuration($track->duration)],
                            ['language', __('Title language'), $track->titlelangname],
                            ['music_note', __('Version'), $track->versionname],
                            ['sell', __('Genre'), $track->genrename],
                            ['layers', __('Subgenre'), $track->subgenrename],
                            ['qr_code', 'ISRC', $track->isrc],
                            ['graphic_eq', __('Instrumental'), $track->instrumental ? __('Yes') : __('No')],
                            $track->instrumental ? null : ['translate', __('Lyrics Language'), $track->lyriclangname],
                            $track->instrumental ? null : ['article', __('Explicit content'), $track->explicitname],
                        ]) as [$icon, $label, $value])
                            <div><i class="material-icons-outlined" aria-hidden="true">{{ $icon }}</i><dt>{{ $label }}</dt><dd>{{ $value ?: $dash }}</dd></div>
                        @endforeach
                    </dl>
                    @if(!empty($track->lyrics))
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-bs-toggle="collapse" data-bs-target="#lyrics-{{ $track->id }}" aria-expanded="false" aria-controls="lyrics-{{ $track->id }}">{{ __('Show/Hide Lyrics') }}</button>
                        <div class="collapse" id="lyrics-{{ $track->id }}"><pre class="sfrd-lyrics">{{ $track->lyrics }}</pre></div>
                    @endif
                </section>
            @endforeach
        </div>

        <div class="tab-pane fade" id="sfrd-credits" role="tabpanel">
            @foreach($tracks as $index => $track)
                <section class="sfrd-panel">
                    <h3><span class="sfrd-no">{{ $index + 1 }}</span>{{ $track->title }}</h3>
                    <div class="sfrd-columns">
                        @foreach([__('Primary artists') => $track->primaryartists, __('Featured artists') => $track->featuredartists] as $label => $list)
                            <div>
                                <h4>{{ $label }}</h4>
                                @forelse($people($list) as $person)
                                    <p>{{ $person->name ?? '' }}
                                        @if($link($person->social ?? null))
                                            <a target="_blank" rel="noopener" href="{{ $link($person->social) }}" aria-label="{{ __('Social profile') }}"><i class="material-icons-outlined">language</i></a>
                                        @endif
                                        @if($link($person->spotify ?? null))
                                            <a target="_blank" rel="noopener" href="{{ $link($person->spotify) }}"><img src="{{ URL::asset('build/images/spotify.png') }}" alt="Spotify" width="20" height="20"></a>
                                        @endif
                                    </p>
                                @empty
                                    <p class="text-muted">{{ $dash }}</p>
                                @endforelse
                            </div>
                        @endforeach
                        @foreach([__('Contributors') => $track->contributors_pretty, __('Production / Engineering') => $track->productions_pretty] as $label => $list)
                            <div>
                                <h4>{{ $label }}</h4>
                                @forelse($list as $person)
                                    <p>{{ $person->name }} ({{ $person->role }})</p>
                                @empty
                                    <p class="text-muted">{{ $dash }}</p>
                                @endforelse
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="tab-pane fade" id="sfrd-splits" role="tabpanel">
            @foreach($tracks as $index => $track)
                @php $sheet = $sheetOf($track); @endphp
                <section class="sfrd-panel">
                    <h3><span class="sfrd-no">{{ $index + 1 }}</span>{{ $track->title }}</h3>
                    @if($sheet && $sheet->members->isNotEmpty())
                        @foreach($roles($sheet) as $line)
                            <p class="mb-1">{{ $line }}</p>
                        @endforeach
                        <div class="text-muted small mt-2">{{ __('Split sheet :number', ['number' => $sheet->internal_number]) }} · {{ ucfirst($sheet->state) }}</div>
                    @else
                        <p class="text-muted mb-0">{{ __('No split sheet yet.') }}</p>
                    @endif
                </section>
            @endforeach
        </div>

        <div class="tab-pane fade" id="sfrd-docs" role="tabpanel">
            <section class="sfrd-panel">
                <h3><i class="material-icons-outlined" aria-hidden="true">description</i>{{ __('Documents') }}</h3>
                @if($release->ipl_url)
                    <a href="{{ $release->ipl_url }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm me-2">{{ __('IPL') }}</a>
                @endif
                @if($canDownload && $release->cover_url)
                    <a href="{{ $release->cover_url }}" download="release-{{ $release->id }}-cover" class="btn btn-outline-primary btn-sm">{{ __('Album Cover') }}</a>
                @endif
                @if(!$release->ipl_url && !($canDownload && $release->cover_url))
                    <p class="text-muted mb-0">{{ __('No documents yet.') }}</p>
                @endif
            </section>
        </div>
    </div>

    @if($release->histories && $release->histories->isNotEmpty())
        <section class="sfrd-panel">
            <h3><i class="material-icons-outlined" aria-hidden="true">history</i>{{ __('Release History') }}</h3>
            <ol class="sfrd-timeline">
                @foreach($release->histories as $history)
                    <li class="is-{{ $history->type }}">
                        <span style="white-space:pre-wrap">{{ $history->message }}</span>
                        <time>{{ $history->created_at?->isoFormat('dddd, LL HH:mm') }}</time>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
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
