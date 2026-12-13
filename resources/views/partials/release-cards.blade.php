{{-- Release cards with a detail dialog each. Public data only: no UPC, ISRC or contact fields. --}}
<ul class="rel">
    @foreach ($releases as $release)
        @php
            $artists = \App\Services\LandingSettings::artists($release);
            $cover = $release->cover && \Illuminate\Support\Facades\Storage::disk('local')->exists((string) $release->cover->identifier)
                ? route('landing.cover', $release) : null;
            $date = $release->releaseddate ?? $release->releaseon;
            $artistId = collect($release->primaryartists)
                ->map(fn ($a) => \App\V2\Domains\Common\Services\SpotifyArtistService::artistId(data_get($a, 'spotify')))
                ->filter()->first();
        @endphp
        <li>
            <button type="button" class="rel-open" data-open="rel-{{ $release->id }}" aria-haspopup="dialog">
                <span class="cover"><span class="art a{{ $loop->index % 4 + 1 }}">@if ($cover)<img src="{{ $cover }}" alt="" loading="lazy" width="300" height="300">@endif</span></span>
                <b>{{ $release->title }}</b>
                <small>{{ $artists }}</small>
            </button>
            <dialog class="rel-modal" id="rel-{{ $release->id }}" aria-labelledby="rel-{{ $release->id }}-title">
                <form method="dialog"><button class="rel-close" aria-label="{{ __('Tutup') }}">&#10005;</button></form>
                <div class="rel-body">
                    <div class="rel-art art a{{ $loop->index % 4 + 1 }}">@if ($cover)<img src="{{ $cover }}" alt="{{ __('Cover') }} {{ $release->title }}" loading="lazy" width="300" height="300">@endif</div>
                    <div>
                        <p class="rel-title" id="rel-{{ $release->id }}-title">{{ $release->title }}</p>
                        <p class="rel-artist">{{ $artists }}</p>
                        <dl>
                            <dt>{{ __('Jenis') }}</dt><dd>{{ $release->type === 'album' ? 'Album' : 'Single' }}</dd>
                            @if ($date)<dt>{{ __('Tanggal rilis') }}</dt><dd>{{ \Illuminate\Support\Carbon::parse($date)->locale(app()->getLocale())->translatedFormat('j F Y') }}</dd>@endif
                            @if ($release->recordlabel)<dt>Label</dt><dd>{{ $release->recordlabel }}</dd>@endif
                        </dl>
                        @if ($release->tracks->isNotEmpty())
                            <ol>@foreach ($release->tracks as $track)<li>{{ $track->title }}</li>@endforeach</ol>
                        @endif
                        <div class="row">
                            <a class="btn spotify" href="{{ route('landing.spotify', $release->id) }}" target="_blank" rel="noopener nofollow">{{ __('Dengarkan di Spotify') }}</a>
                            @if ($artistId)<a class="btn" href="https://open.spotify.com/artist/{{ $artistId }}" target="_blank" rel="noopener">{{ __('Profil artis') }}</a>@endif
                        </div>
                    </div>
                </div>
            </dialog>
        </li>
    @endforeach
</ul>
