<div class="row pb-5">
    @php
        $formatDuration = function ($seconds) {
            $seconds = (int) $seconds;
            if ($seconds <= 0) {
                return '—';
            }

            return floor($seconds / 60) . ':' . str_pad($seconds % 60, 2, '0', STR_PAD_LEFT);
        };
        $totalDuration = $release->tracks->sum(fn ($track) => (int) $track->duration);
    @endphp
    <div class="col-12 album-detail">
        <div class="row justify-content-start">
            <div class="col-md-4 d-flex flex-column align-items-center">
                @if($release->cover_url)
                    <img class="album-cover mb-3" src="{{ $release->cover_url }}" loading="lazy" alt="{{ __('Album Cover') }}"
                        onerror="this.onerror=null;this.src='/build/images/album-placeholder.webp';">
                @else
                    <img class="album-cover mb-3" src="{{ URL::asset('build/images/album-placeholder.webp') }}"
                        loading="lazy" alt="{{ __('Album Cover') }}">
                @endif
                @if($canDownload ?? true)
                    <a href="{{ $release->cover_url }}" download="release-{{$release->id}}-cover"
                        class="btn btn-outline-primary btn-sm mb-3" style="width: fit-content"><i class="bx bx-download"></i> {{ __('Album Cover') }}</a>
                @endif
            </div>
            <div class="col-md-8">
                <div class="album-title-status">
                    <h2 class="fw-bold mb-0">{{ $release->title }}</h2>
                </div>
                @php
                    $primaryartists = [];
                    if ($release->primaryartists) {
                        foreach ($release->primaryartists ?? [] as $artist) {
                            if (is_string($artist)) {
                                $primaryartists[] = $artist;
                            } else {
                                $primaryartists[] = is_array($artist) ? ($artist['name'] ?? '') : ($artist->name ?? '');
                            }
                        }
                    }
                @endphp
                <div class="album-artist mb-2">{{ implode(', ', $primaryartists) }}</div>
                <div class="album-status mb-3">
                    @include('components.badge-release', ['status' => $release->status])
                </div>
                <div class="row">
                    <div class="col-lg-6">
                        <table class="table table-borderless album-items">
                            <tbody>
                                <tr>
                                    <td>{{ __('Planned Release Date') }}</td>
                                    <td>{{ \Carbon\Carbon::parse($release->releaseon)->isoFormat('LL') }}</td>
                                </tr>
                                @if($release->released)
                                    <tr>
                                        <td>{{ __('Original Released Date') }}</td>
                                        <td>{{ \Carbon\Carbon::parse($release->releaseddate)->isoFormat('LL') }}</td>
                                    </tr>
                                @endif
                                @if($release->tiktok_ytmusic_rerelease_date)
                                    <tr>
                                        <td>{{ __('TikTok & YouTube Music Pre-Release Date') }}</td>
                                        <td>{{ \Carbon\Carbon::parse($release->tiktok_ytmusic_rerelease_date)->isoFormat('LL') }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td>{{ __('Version') }}</td>
                                    <td>{{ $release->versionname }} @if($release->ipl_url) <small><a
                                    href="{{ $release->ipl_url }}" target="_blank">{{ __('IPL') }}</a></small> @endif
                                    </td>
                                </tr>
                                <tr>
                                    <td>{{ __('Genre') }}</td>
                                    <td>{{ $release->genrename }}</td>
                                </tr>
                                <tr>
                                    <td>{{ __('Subgenre') }}</td>
                                    <td>{{ $release->subgenrename }}</td>
                                </tr>
                                <tr>
                                    <td>{{ __('Title Language') }}</td>
                                    <td>{{ $release->titlelangname }}</td>
                                </tr>
                                <tr>
                                    <td>UPC</td>
                                    <td>{{ $release->upc }}</td>
                                </tr>
                                <tr>
                                    <td>{{ __('Record Label') }}</td>
                                    <td>{{ $release->recordlabel }}</td>
                                </tr>
                                <tr>
                                    <td>{{ __('Total Duration') }}</td>
                                    <td>{{ $formatDuration($totalDuration) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="col-lg-6">
                        <table class="table table-borderless album-items">
                            <tbody>
                                <tr>
                                    <td>{{ __('Primary Artists') }}</td>
                                    <td>
                                        <ul>
                                            @php $artist = null; @endphp
                                            @foreach(($release->primaryartists ?? []) as $artist)
                                                <li>
                                                    @if(is_string($artist))
                                                        {{ $artist }}
                                                    @else
                                                        @php
                                                            $artistName = is_array($artist) ? ($artist['name'] ?? '') : ($artist->name ?? '');
                                                            $socialUrl = is_array($artist) ? ($artist['social'] ?? null) : ($artist->social ?? null);
                                                            $spotifyUrl = is_array($artist) ? ($artist['spotify'] ?? null) : ($artist->spotify ?? null);
                                                            if ($socialUrl && !str_starts_with($socialUrl, 'https://')) {
                                                                $socialUrl = 'https://' . ltrim($socialUrl, '/');
                                                            }
                                                            if ($spotifyUrl && !str_starts_with($spotifyUrl, 'https://')) {
                                                                $spotifyUrl = 'https://' . ltrim($spotifyUrl, '/');
                                                            }
                                                        @endphp
                                                        {{ $artistName }}
                                                        @if($socialUrl)
                                                            <a target="_blank" href="{{ $socialUrl }}">
                                                                <span class="material-symbols-outlined"
                                                                    style="vertical-align: middle"> language </span>
                                                            </a>
                                                        @endif
                                                        @if($spotifyUrl)
                                                            <a target="_blank" href="{{ $spotifyUrl }}">
                                                                <img src="{{ URL::asset('build/images/spotify.png') }}"
                                                                    alt="spotify" style="width: 24px; height:24px">
                                                            </a>
                                                        @endif
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>

                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @if($release->reason && $release->status == 'rejected')
        <div class="alert alert-danger">
            <div class="d-flex align-items-center">
                <div class="ms-3">
                    <h6 class="mb-0 text-danger">{{ __('Rejection Reason') }}</h6>
                    <div>
                        {{ $release->reason }}
                        
                        @if($release->previous_rejected_status)
                        <div class="mt-3">
                            {{-- i18n: split around the status badge --}}
                            {{ __('Previous Status:') }} @include('components.badge-release', ['status' => $release->previous_rejected_status])
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
    <div class="col-12 track-information">
        <h3 class="section-toggle-heading">
            <button type="button" class="section-toggle-btn" data-bs-toggle="collapse"
                data-bs-target="#track-info-collapse" aria-expanded="false" aria-controls="track-info-collapse">
                {{ __('Track Information') }}
                <span class="section-toggle-icon" aria-hidden="true"></span>
            </button>
        </h3>
        <div id="track-info-collapse" class="collapse">
            <div class="accordion" id="track-list">
                @foreach($release->tracks as $index => $track)
                    @php
                        $primaryartists = [];
                        if ($track->primaryartists) {
                            foreach ($track->primaryartists as $artist) {
                                if (is_string($artist)) {
                                    $primaryartists[] = $artist;
                                } else {
                                    $primaryartists[] = $artist->name;
                                }
                            }
                        }
                    @endphp
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="flush-{{ $index }}">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                data-bs-target="#collapse-{{ $index }}" aria-expanded="false"
                                aria-controls="collapse-{{ $index }}">
                                <div class="track-number">{{ $index + 1 }}</div>
                                <div class=" d-flex flex-column w-100">
                                    <span class="track-title">{{ $track->title }}</span>
                                    <span class="track-artist">{{ implode(', ', ($primaryartists)) }}</span>
                                </div>
                            </button>
                        </h2>
                        <div id="collapse-{{ $index }}" class="accordion-collapse collapse"
                            aria-labelledby="flush-{{ $index }}" data-bs-parent="#track-list">
                            <div class="track-detail accordion-body">
                                <div class="row">
                                    @if(($canDownload ?? true) && ($track->full_exists || $track->trimmed_exists))
                                        <div class="col-12 mb-3 border-bottom">
                                            <div class="row justify-content-around text-center">
                                                <div class="col-lg-4 mb-2">
                                                    @if($track->full_exists)
                                                        <span class="fw-bold">{{ __('Full Track') }}</span>
                                                        @if($track->full_file->identifier)
                                                            <p class="text-center my-0">{{ $track->full_name }}</p>
                                                            <audio preload="none" controls src="{{ $track->full_url }}" class="w-100"></audio>
                                                        @endif
                                                        <a href="{{ $track->full_url }}"
                                                            download="release-{{ $release->id }}-track-{{ $track->id }}"
                                                            class="btn btn-sm btn-download btn-outline-primary m-1"
                                                            onclick="event.stopImmediatePropagation();"><i
                                                                class="bx bx-download"></i> {{ __('Track') }}</a>
                                                    @endif
                                                </div>
                                                <div class="col-lg-4 mb-2">
                                                    @if($track->trimmed_exists)
                                                        <span class="fw-bold">{{ __('Trimmed Track') }}</span>
                                                        @if($track->trimmed_file->identifier)
                                                            <p class="text-center my-0">{{ $track->trimmed_name }}</p>
                                                            <audio preload="none" controls src="{{ $track->trimmed_url }}" class="w-100"></audio>
                                                        @endif
                                                        <a href="{{ $track->trimmed_url }}"
                                                            download="release-{{ $release->id }}-track-{{ $track->id }}-trimmed"
                                                            class="btn btn-sm btn-download btn-outline-primary m-1"
                                                            onclick="event.stopImmediatePropagation();"><i
                                                                class="bx bx-download"></i> {{ __('Trimmed') }}</a>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                    <div class="col-lg-4">
                                        <table class="table table-borderless album-items">
                                            <tr>
                                                <td>{{ __('Title') }}</td>
                                                <td>{{ $track->title }}</td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('Duration') }}</td>
                                                <td>{{ $formatDuration($track->duration) }}</td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('Title language') }}</td>
                                                <td>{{ $track->titlelangname }}</td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('Version') }}</td>
                                                <td>{{ $track->versionname }}</td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('Genre') }}</td>
                                                <td>{{ $track->genrename }}</td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('Subgenre') }}</td>
                                                <td>{{ $track->subgenrename }}</td>
                                            </tr>
                                            <tr>
                                                <td>ISRC</td>
                                                <td>{{ $track->isrc }}</td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('Instrumental') }}</td>
                                                <td>{{ $track->instrumental ? __('Yes') : __('No') }}</td>
                                            </tr>
                                            @if(!$track->instrumental)
                                                <tr>
                                                    <td>{{ __('Lyrics Language') }}</td>
                                                    <td>{{ $track->lyriclangname }}</td>
                                                </tr>
                                                <tr>
                                                    <td>{{ __('Explicit content') }}</td>
                                                    <td>{{ $track->explicitname }}</td>
                                                </tr>
                                            @endif
                                        </table>
                                    </div>
                                    <div class="col-lg-4">
                                        <table class="table table-borderless album-items">
                                            <tr>
                                                <td>{{ __('Primary artists') }}</td>
                                                <td>
                                                    @if(!empty($track->primaryartists))
                                                        <ul class="ps-0 mb-0" style="list-style: none;">
                                                            @foreach(($track->primaryartists) as $artist)
                                                                <li>
                                                                    @if(is_string($artist))
                                                                        {{ $artist }}
                                                                    @else
                                                                        {{ $artist->name }}
                                                                        @php
                                                                            $socialUrl = $artist->social ?? null;
                                                                            $spotifyUrl = $artist->spotify ?? null;
                                                                            if ($socialUrl && !str_starts_with($socialUrl, 'https://')) {
                                                                                $socialUrl = 'https://' . ltrim($socialUrl, '/');
                                                                            }
                                                                            if ($spotifyUrl && !str_starts_with($spotifyUrl, 'https://')) {
                                                                                $spotifyUrl = 'https://' . ltrim($spotifyUrl, '/');
                                                                            }
                                                                        @endphp
                                                                        @if($socialUrl)
                                                                            <a target="_blank" href="{{ $socialUrl }}">
                                                                                <span class="material-symbols-outlined"
                                                                                    style="vertical-align: middle"> language </span>
                                                                            </a>
                                                                        @endif
                                                                        @if($spotifyUrl)
                                                                            <a target="_blank" href="{{ $spotifyUrl }}">
                                                                                <img src="{{ URL::asset('build/images/spotify.png') }}"
                                                                                    alt="spotify" style="width: 24px; height:24px">
                                                                            </a>
                                                                        @endif
                                                                    @endif
                                                                </li>
                                                            @endforeach
                                                        </ul>
                                                    @endif
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('Featured artists') }}</td>
                                                <td>
                                                    @if(!empty($track->featuredartists))
                                                        <ul class="ps-0 mb-0" style="list-style: none;">
                                                            @foreach(($track->featuredartists) as $artist)
                                                                <li>
                                                                    @if(is_string($artist))
                                                                        {{ $artist }}
                                                                    @else
                                                                        {{ $artist->name }}
                                                                        @php
                                                                            $socialUrl = $artist->social ?? null;
                                                                            $spotifyUrl = $artist->spotify ?? null;
                                                                            if ($socialUrl && !str_starts_with($socialUrl, 'https://')) {
                                                                                $socialUrl = 'https://' . ltrim($socialUrl, '/');
                                                                            }
                                                                            if ($spotifyUrl && !str_starts_with($spotifyUrl, 'https://')) {
                                                                                $spotifyUrl = 'https://' . ltrim($spotifyUrl, '/');
                                                                            }
                                                                        @endphp
                                                                        @if($socialUrl)
                                                                            <a target="_blank" href="{{ $socialUrl }}">
                                                                                <span class="material-symbols-outlined"
                                                                                    style="vertical-align: middle"> language </span>
                                                                            </a>
                                                                        @endif
                                                                        @if($spotifyUrl)
                                                                            <a target="_blank" href="{{ $spotifyUrl }}">
                                                                                <img src="{{ URL::asset('build/images/spotify.png') }}"
                                                                                    alt="spotify" style="width: 24px; height:24px">
                                                                            </a>
                                                                        @endif
                                                                    @endif
                                                                </li>
                                                            @endforeach
                                                        </ul>
                                                    @endif
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('Songwriter') }}</td>
                                                <td>
                                                    {{-- v2: the split sheet is the roster of record, not the track's own JSON.
                                                         Sheets are keyed by id and prepared by the controller. --}}
                                                    @php $sheet = $track->split_sheet_id ? ($splitSheets[$track->split_sheet_id] ?? null) : null; @endphp
                                                    @if($sheet && $sheet->members->isNotEmpty())
                                                        <ul class="ps-0 mb-0" style="list-style: none;">
                                                            @foreach($sheet->members as $member)
                                                                @if($member->role === 'author_composer')
                                                                    <li>{{ $member->name }} ({{ \App\Enums\SongwriterRole::tryFrom('author')?->label() ?? '—' }})
                                                                    </li>
                                                                    <li>{{ $member->name }} ({{ \App\Enums\SongwriterRole::tryFrom('composer')?->label() ?? '—' }})
                                                                    </li>
                                                                @else
                                                                    <li>{{ $member->name }} ({{ \App\Enums\SongwriterRole::tryFrom($member->role ?? '')?->label() ?? '—' }})
                                                                    </li>
                                                                @endif
                                                            @endforeach
                                                        </ul>
                                                        <div class="text-muted small mt-1">
                                                            {{ __('Split sheet :number', ['number' => $sheet->internal_number]) }} · {{ ucfirst($sheet->state) }}
                                                        </div>
                                                    @else
                                                        <span class="text-muted">{{ __('No split sheet yet.') }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="col-lg-4">
                                        <table class="table table-borderless album-items">
                                            <tr>
                                                <td>{{ __('Contributors') }}</td>
                                                <td>
                                                    @if(!empty($track->contributors_pretty))
                                                        <ul class="ps-0 mb-0" style="list-style: none;">
                                                            @foreach($track->contributors_pretty as $contributor)
                                                                <li>{{ $contributor->name }} ({{ $contributor->role }})</li>
                                                            @endforeach
                                                        </ul>
                                                    @endif
                                                </td>
                                            </tr>
                                            <tr>
                                                <td>{{ __('Production / Engineering') }}</td>
                                                <td>
                                                    @if(!empty($track->productions))
                                                        <ul class="ps-0 mb-0" style="list-style: none;">
                                                            @foreach($track->productions_pretty as $production)
                                                                <li>{{ $production->name }} ({{ $production->role }})</li>
                                                            @endforeach
                                                        </ul>
                                                    @endif
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                                @if(!empty($track->lyrics))
                                    <div class="d-flex justify-content-end mb-2">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse"
                                            data-bs-target="#lyrics-{{$track->id}}" aria-expanded="false"
                                            aria-controls="lyrics-{{$track->id}}">
                                            {{ __('Show/Hide Lyrics') }}
                                        </button>
                                    </div>
                                    <div class="collapse" id="lyrics-{{$track->id}}">
                                        <div class="card card-body">
                                            <pre>{{ $track->lyrics }}</pre>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @if($release->histories && $release->histories->isNotEmpty())
        <div class="col-12 mt-4">
            <h3 class="section-toggle-heading">
                <button type="button" class="section-toggle-btn" data-bs-toggle="collapse"
                    data-bs-target="#release-history-collapse" aria-expanded="false"
                    aria-controls="release-history-collapse">
                    {{ __('Release History') }}
                    <span class="section-toggle-icon" aria-hidden="true"></span>
                </button>
            </h3>
            <div id="release-history-collapse" class="collapse">
                <div class="release-timeline">
                    @foreach($release->histories as $history)
                        @php
                            $timelineVariant = 'secondary';
                            if ($history->type === 'waiting') {
                                $timelineVariant = 'warning';
                            } elseif ($history->type === 'rejected') {
                                $timelineVariant = 'danger';
                            } elseif ($history->type === 'accepted') {
                                $timelineVariant = 'success';
                            }
                        @endphp
                        <div class="release-timeline-item">
                            <div class="release-timeline-marker release-timeline-marker--{{ $timelineVariant }}"
                                aria-hidden="true"></div>
                            <div class="release-timeline-content">
                                <div class="release-timeline-header">
                                    <span class="release-timeline-action"
                                        style="white-space:pre-wrap">{{ $history->message }}</span>
                                    <span
                                        class="release-timeline-date">{{ $history->created_at?->isoFormat('dddd, LL HH:mm') }}</span>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>

@push('css')
    <link href="{{ URL::asset('build/css/album.css') }}" rel="stylesheet" />
    <style>
        .accordion-button::after {
            margin-left: 1em;
        }

        /* Collapsible section headings (Track Information, Release History) */
        .section-toggle-heading {
            margin-bottom: 0.75rem;
        }

        .section-toggle-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0;
            border: 0;
            background: none;
            font-size: inherit;
            font-weight: 700;
            color: inherit;
            cursor: pointer;
            text-align: left;
        }

        .section-toggle-btn:hover {
            color: var(--bs-primary);
        }

        .section-toggle-icon {
            display: inline-block;
            width: 0.6rem;
            height: 0.6rem;
            border-right: 2px solid currentColor;
            border-bottom: 2px solid currentColor;
            transform: rotate(45deg);
            margin-left: 0.15rem;
            transition: transform 0.2s ease;
        }

        .section-toggle-btn[aria-expanded="false"] .section-toggle-icon {
            transform: rotate(-135deg);
        }

        table.album-items {
            width: fit-content;
        }

        .album-items td:first-child {
            color: var(--bs-secondary-color) !important;
            padding-left: 0px;
            white-space: normal;
            font-size: 1em;
            max-width: 160px;
        }

        [data-bs-theme=dark] .album-items td:last-child {
            color: white;
        }

        [data-bs-theme=semi-dark] .album-items td:last-child {
            color: black;
        }

        .album-items td:last-child {
            font-weight: 700;
            padding-right: 0px;
            font-size: 1.1em;
        }

        .album-items td {
            padding-top: 3px;
            padding-bottom: 3px
        }

        @media (max-width: 768px) {
            .album-items td:first-child {
                width: 50%;
                text-align: right;
            }

            .album-items td:last-child {
                width: 50%;
                text-align: left;
            }
        }

        /* Release history timeline */
        .release-timeline {
            position: relative;
            padding-left: 1.5rem;
        }

        .release-timeline::before {
            content: '';
            position: absolute;
            left: 0.375rem;
            top: 0.5rem;
            bottom: 0.5rem;
            width: 2px;
            background: var(--bs-border-color);
            border-radius: 1px;
        }

        .release-timeline-item {
            position: relative;
            padding-bottom: 1.25rem;
        }

        .release-timeline-item:last-child {
            padding-bottom: 0;
        }

        .release-timeline-marker {
            position: absolute;
            left: -1.5rem;
            top: 0.25rem;
            width: 0.75rem;
            height: 0.75rem;
            border-radius: 50%;
            border: 2px solid var(--bs-body-bg);
            box-shadow: 0 0 0 1px var(--bs-border-color);
        }

        .release-timeline-marker--warning {
            background-color: var(--bs-warning);
        }

        .release-timeline-marker--danger {
            background-color: var(--bs-danger);
        }

        .release-timeline-marker--success {
            background-color: var(--bs-success);
        }

        .release-timeline-marker--secondary {
            background-color: var(--bs-secondary);
        }

        .release-timeline-header {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 0.35rem 0.75rem;
        }

        .release-timeline-by {
            font-size: 0.9em;
        }

        .release-timeline-date {
            font-size: 0.85em;
            color: var(--bs-secondary-color);
            margin-left: auto;
        }

        .release-timeline-message {
            margin-top: 0.25rem;
        }
    </style>
@endpush