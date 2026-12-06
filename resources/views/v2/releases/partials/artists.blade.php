{{-- Artist names with their social and Spotify links. --}}
@forelse($list as $person)
    <div class="sfrd-person">
        <span>{{ $person->name ?? '' }}</span>
        @if($social = $link($person->social ?? null))
            <a target="_blank" rel="noopener" href="{{ $social }}">
                @if(str_contains($social, 'instagram.com'))
                    <img src="{{ asset('images/instagram.svg') }}" alt="Instagram" width="22" height="22">
                @else
                    <i class="material-icons-outlined" aria-label="{{ __('Social profile') }}">language</i>
                @endif
            </a>
        @endif
        @if($spotify = $link($person->spotify ?? null))
            <a target="_blank" rel="noopener" href="{{ $spotify }}"><img src="{{ asset('images/spotify.svg') }}" alt="Spotify" width="22" height="22"></a>
        @endif
    </div>
@empty
    —
@endforelse
