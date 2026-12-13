@php
    // $base is '' on the landing page itself and the home URL elsewhere.
    $hasContact = $c['show_contact'] && ($c['email'] || $c['whatsapp'] || $c['address']);
    $footWa = $hasContact ? preg_replace('/^0/', '62', preg_replace('/\D/', '', (string) $c['whatsapp'])) : '';
@endphp
<footer>
    <div class="wrap ft-grid">
        <div class="ft-brand">
            <a href="{{ url('/') }}"><img src="{{ asset('images/logo-putih.webp') }}" alt="SoundFresh" width="160" height="32" loading="lazy"></a>
            <p>{{ __('Aggregator musik dan publishing untuk musisi Indonesia.') }}</p>
            @if ($footWa)<a class="ft-cta" href="https://wa.me/{{ $footWa }}" target="_blank" rel="noopener">{{ __('Chat di WhatsApp') }} <span aria-hidden="true">→</span></a>@endif
        </div>
        <nav aria-label="{{ __('Jelajahi') }}">
            <h2>{{ __('Jelajahi') }}</h2>
            <a href="{{ $base }}#konten">{{ $c['nav_home'] }}</a>
            <a href="{{ $base }}#layanan">{{ $c['nav_services'] }}</a>
            <a href="{{ route('landing.releases') }}">{{ $c['nav_releases'] }}</a>
            @if (\App\Models\Article::latestPublished(1)->isNotEmpty())<a href="{{ route('articles.index') }}">{{ __('Artikel') }}</a>@endif
        </nav>
        <nav class="legal" aria-label="{{ __('Informasi') }}">
            <h2>{{ __('Informasi') }}</h2>
            <a href="{{ route('landing.privacy') }}">{{ $c['footer_privacy'] }}</a>
            <a href="{{ route('register.tnc') }}">{{ $c['footer_terms'] }}</a>
            @if ($hasContact)<a href="{{ $base }}#kontak">{{ $c['footer_contact'] }}</a>@endif
        </nav>
    </div>
    <div class="wrap ft-bottom">
        <span>© {{ date('Y') }} SoundFresh</span>
        <a class="ft-top" href="#">{{ __('Kembali ke atas') }} <span aria-hidden="true">↑</span></a>
    </div>
</footer>
