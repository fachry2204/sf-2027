@php
    // $base is '' on the landing page itself and the home URL elsewhere.
    $hasContact = $c['show_contact'] && ($c['email'] || $c['whatsapp'] || $c['address']);
@endphp
<footer>
    <div class="wrap">
        <img src="{{ asset('images/logo-putih.webp') }}" alt="SoundFresh" width="160" height="32">
        <nav class="legal" aria-label="{{ __('Informasi') }}">
            <a href="{{ route('landing.privacy') }}">{{ $c['footer_privacy'] }}</a>
            <a href="{{ route('register.tnc') }}">{{ $c['footer_terms'] }}</a>
            @if ($hasContact)<a href="{{ $base }}#kontak">{{ $c['footer_contact'] }}</a>@endif
        </nav>
        <span>© {{ date('Y') }} SoundFresh</span>
    </div>
    <div class="big" aria-hidden="true">{{ $c['footer_big'] }}</div>
</footer>
