@php
    $email = $c['email'];
    $wa = preg_replace('/^0/', '62', preg_replace('/\D/', '', $c['whatsapp']));
    $address = $c['address'];
    $hasCover = fn ($r) => $r && $r->cover && \Illuminate\Support\Facades\Storage::disk('local')->exists((string) $r->cover->identifier);
    $hasContact = $c['show_contact'] && ($email || $wa || $address);
    $platforms = \App\Services\LandingSettings::lines($c['platforms']);
    $words = \App\Services\LandingSettings::lines($c['tape_words']);
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    @include('partials.landing-seo', ['title' => $c['seo_title'], 'description' => $c['seo_description'],
        'canonical' => url('/'), 'noindex' => request()->routeIs('admin.*')])
    @php
        $schema = ['@context' => 'https://schema.org', '@graph' => [
            array_filter([
                '@type' => 'Organization', '@id' => url('/').'#organization', 'name' => 'SoundFresh', 'url' => url('/'),
                'logo' => asset('images/og-soundfresh.png'), 'description' => $c['seo_description'],
                'email' => $c['email'], 'telephone' => $c['whatsapp'],
                'address' => $c['address'] ? ['@type' => 'PostalAddress', 'streetAddress' => $c['address'], 'addressCountry' => 'ID'] : null,
            ]),
            ['@type' => 'WebSite', 'name' => 'SoundFresh', 'url' => url('/'), 'inLanguage' => app()->getLocale(), 'publisher' => ['@id' => url('/').'#organization']],
        ]];
        if (! $c['show_contact']) { unset($schema['@graph'][0]['email'], $schema['@graph'][0]['telephone'], $schema['@graph'][0]['address']); }
    @endphp
    {{-- JSON_HEX_TAG keeps admin-typed text from closing the script element. --}}
    <script type="application/ld+json">{!! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <meta name="theme-color" content="#0a0809">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/sf-landing.css') }}?v={{ filemtime(public_path('css/sf-landing.css')) }}" rel="stylesheet">
</head>
<body>
<a class="skip" href="#konten">{{ __('Langsung ke isi') }}</a>
<div class="glow glow-red" aria-hidden="true"></div>
<div class="glow glow-orange" aria-hidden="true"></div>

@include('partials.landing-header', ['base' => ''])

<main id="konten">
    @php $videoId = preg_match('~(?:youtu\.be/|[?&]v=|/embed/|/shorts/)([\w-]{11})~', (string) $c['hero_video'], $m) ? $m[1] : null; @endphp
    <div class="wrap hero {{ $videoId ? 'has-video' : '' }}">
        @if ($videoId)
            {{-- Decoration only: muted (browsers refuse to autoplay with sound), looping, not clickable. --}}
            <div class="hero-video" aria-hidden="true">
                <iframe src="https://www.youtube-nocookie.com/embed/{{ $videoId }}?autoplay=1&mute=1&loop=1&playlist={{ $videoId }}&controls=0&playsinline=1&rel=0&modestbranding=1&disablekb=1&iv_load_policy=3"
                    title="" tabindex="-1" allow="autoplay; encrypted-media" referrerpolicy="strict-origin-when-cross-origin"></iframe>
            </div>
        @endif
        <div>
            {{-- The label sits inside the h1 so the main heading names what SoundFresh is. --}}
            <h1>{{ $c['hero_title1'] }} <br><em>{{ $c['hero_title2'] }}</em> <br><span class="hl">{{ $c['hero_title3'] }}<svg viewBox="0 0 200 18" preserveAspectRatio="none" aria-hidden="true"><path d="M3 13C40 2 60 16 100 9s70-8 97-2"/></svg></span></h1>
            <p>{{ $c['hero_lead'] }}</p>
            <div class="row">
                <a class="btn main" href="{{ route('register') }}">{{ $c['hero_primary'] }}</a>
                <a class="btn" href="#layanan">{{ $c['hero_secondary'] }}</a>
            </div>
            <div class="people"><span aria-hidden="true"><i class="a1"></i><i class="a2"></i><i class="a3"></i><i class="a4"></i></span>{{ $c['hero_people'] }}</div>
        </div>

        {{-- Featured release from Admin > Landing Page; without one this is decoration with example figures. --}}
        <div class="stage" @if (! $featured) aria-hidden="true" @endif>
            <div class="ring r1"></div>
            <div class="ring r2"></div>
            <div class="vinyl"></div>
            <div class="sleeve">
                @if ($hasCover($featured))
                    <img src="{{ route('landing.cover', $featured) }}" alt="{{ __('Cover') }} {{ $featured->title }}" width="370" height="370">
                @else
                <svg viewBox="0 0 370 370">
                    <circle cx="250" cy="130" r="68" fill="#ffd9a0"/>
                    <g fill="none" stroke="#fff" stroke-opacity=".35"><path d="M0 232Q90 196 185 232T370 232"/><path d="M0 252Q90 216 185 252T370 252"/><path d="M0 272Q90 236 185 272T370 272"/></g>
                </svg>
                @endif
                {{-- Real covers carry their own lettering; the title goes to the card below instead. --}}
                @unless ($hasCover($featured) && $c['show_cards'])
                <b>{{ $featured->title ?? $c['sleeve_title'] }}</b>
                @endunless
                @if ($featured && ! $c['show_cards'])
                <a class="play" href="{{ route('landing.spotify', $featured) }}" target="_blank" rel="noopener nofollow" aria-label="{{ __('Dengarkan di Spotify') }}: {{ $featured->title }}"><svg viewBox="0 0 14 14" aria-hidden="true"><path d="M3 1l10 6-10 6z"/></svg></a>
                @endif
            </div>
            @if (! $c['show_cards'])
            @elseif ($featured)
            {{-- No example figures next to a real artist: they would read as that artist's earnings. --}}
            <div class="float f1">{{ $c['featured_label'] }}<b>{{ \App\Services\LandingSettings::artists($featured) }}</b></div>
            <div class="float f2">{{ $featured->type === 'album' ? 'Album' : 'Single' }}<b>{{ $featured->title }}</b>
                <div class="mini">
                    <a class="play" href="{{ route('landing.spotify', $featured) }}" target="_blank" rel="noopener nofollow" aria-label="{{ __('Dengarkan di Spotify') }}: {{ $featured->title }}"><svg viewBox="0 0 14 14" aria-hidden="true"><path d="M3 1l10 6-10 6z"/></svg></a>
                    <div class="wave" aria-hidden="true">@foreach ([30, 55, 40, 75, 60, 35, 80, 100, 65, 45, 70, 90, 55, 38, 62, 85] as $h)<i style="height:{{ $h }}%"></i>@endforeach</div>
                </div>
            </div>
            <div class="float f3"><span class="dot" aria-hidden="true"><svg viewBox="0 0 14 14"><path d="M3 1l10 6-10 6z"/></svg></span><span>{{ __('Status rilis') }}<b>{{ config('release-status.released.0') }}</b></span></div>
            @else
            <div class="float f1">{{ $c['royalty_label'] }}<b>{{ $c['royalty_amount'] }}</b></div>
            <div class="float f2">{{ $c['streaming_label'] }}
                <div class="wave">@foreach ([30, 55, 40, 75, 60, 35, 80, 100, 65, 45, 70, 90, 55, 38, 62, 85] as $h)<i style="height:{{ $h }}%"></i>@endforeach</div>
            </div>
            <div class="float f3"><span class="dot"><svg viewBox="0 0 14 14"><path d="M3 1l10 6-10 6z"/></svg></span><span>{{ $c['example_status_label'] }}<b>{{ config('release-status.released.0') }}</b></span></div>
            @endif
        </div>
    </div>

    @include('partials.landing-tape')

    {{-- Real totals only; a card with nothing to show stays hidden. --}}
    @if ($stats && array_filter($stats))
        <section class="wrap" id="angka">
            <div class="head">
                <h2>{{ $c['stats_title'] }}</h2>
                <p>{{ $c['stats_lead'] }}</p>
            </div>
            <ul class="stats">
                @foreach ([
                    ['artists', __('Artis'), $c['stat_artists'], 'M12 12a5 5 0 1 0 0-10 5 5 0 0 0 0 10zm-9 10a9 9 0 0 1 18 0z'],
                    ['tracks', 'Track', $c['stat_tracks'], 'M9 3v11.1A4 4 0 1 0 11 17.5V8l8-2v6.1a4 4 0 1 0 2 3.4V0z'],
                    ['albums', 'Album', $c['stat_albums'], 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 13a3 3 0 1 1 0-6 3 3 0 0 1 0 6z'],
                ] as [$key, $label, $text, $icon])
                    @if ($stats[$key])
                        <li>
                            <span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><path fill-rule="evenodd" d="{{ $icon }}"/></svg></span>
                            <b>{{ number_format($stats[$key], 0, ',', '.') }}</b>
                            <strong>{{ $label }}</strong>
                            <span>{{ $text }}</span>
                        </li>
                    @endif
                @endforeach
            </ul>
        </section>
    @endif

    <section class="wrap" id="layanan">
        <div class="head">
            <h2>{{ $c['services_title'] }}</h2>
            <p>{{ $c['services_lead'] }}</p>
        </div>
        <div class="bento">
            <article class="tile hot">
                <h3>{{ $c['service1_title'] }}</h3>
                <p>{{ $c['service1_text'] }}</p>
                <ul class="pills">@foreach ($platforms as $p)<li>@if ($logo = \App\Services\LandingSettings::logo($p))<img src="{{ asset($logo) }}" alt="" width="20" height="20" loading="lazy">@endif{{ $p }}</li>@endforeach</ul>
                <svg class="globe" viewBox="0 0 200 200" aria-hidden="true"><circle cx="100" cy="100" r="92"/><ellipse cx="100" cy="100" rx="62" ry="92"/><ellipse cx="100" cy="100" rx="28" ry="92"/><path d="M8 100h184M20 55h160M20 145h160"/></svg>
            </article>
            <article class="tile cream">
                <h3>{{ $c['service2_title'] }}</h3>
                <p>{{ $c['service2_text'] }}</p>
                <div class="doc" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
            </article>
            <article class="tile">
                <h3>{{ $c['service3_title'] }}</h3>
                <p>{{ $c['service3_text'] }}</p>
                <div class="cols" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
            </article>
        </div>
    </section>

    @if ($releases->isNotEmpty())
        <section class="wrap" id="rilis">
            <div class="head"><h2>{{ $c['releases_title'] }}</h2></div>
            @include('partials.release-cards', ['releases' => $releases])
            <p class="more"><a class="btn main" href="{{ route('landing.releases') }}">{{ $c['releases_more'] }}</a></p>
        </section>
    @endif

    @php $posts = \App\Models\Article::latestPublished(3); @endphp
    @if ($posts->isNotEmpty())
        <section class="wrap" id="artikel">
            <div class="head">
                <h2>{{ __('Artikel terbaru') }}</h2>
                <a class="btn" href="{{ route('articles.index') }}">{{ __('Semua artikel') }}</a>
            </div>
            @include('articles._cards', ['articles' => $posts])
        </section>
    @endif

    @php
        $faqGroups = [];
        foreach ([['faq_agg_title', 'faq_q', 'faq_a'], ['faq_pub_title', 'faq_p', 'faq_pa']] as [$title, $q, $a]) {
            $items = [];
            foreach (range(1, 5) as $n) {
                if ($c["{$q}{$n}"] !== '' && $c["{$a}{$n}"] !== '') {
                    $items[] = [$c["{$q}{$n}"], $c["{$a}{$n}"]];
                }
            }
            if ($items) {
                $faqGroups[] = [$c[$title], $items];
            }
        }
        $faq = array_merge(...array_column($faqGroups, 1) ?: [[]]);
    @endphp
    @if ($c['show_faq'] && $faq)
        <section class="wrap" id="faq">
            <div class="head faq-head"><h2>{{ $c['faq_title'] }}</h2></div>
            <div class="faq">
                @foreach ($faqGroups as [$groupTitle, $items])
                    <div class="faq-col">
                        <h3>{{ $groupTitle }}</h3>
                        @foreach ($items as [$question, $answer])
                            <details name="faq" @if ($loop->first && $loop->parent->first) open @endif>
                                <summary><h4>{{ $question }}</h4></summary>
                                <p>{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(
            fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faq)],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    @endif

    @if ($c['show_cta'])
    <div class="wrap">
        <div class="cta">
            <h2>{{ $c['cta_title'] }}</h2>
            <p>{{ $c['cta_text'] }}</p>
            <a class="btn light" href="{{ route('register') }}">{{ $c['cta_button'] }}</a>
        </div>
    </div>
    @endif

    @if ($hasContact)
        <section class="wrap contact" id="kontak">
            <div class="ct-head">
                <h2>{{ $c['contact_title'] }}</h2>
                <p>{{ __('Pilih cara yang paling mudah untuk menghubungi kami.') }}</p>
            </div>
            <div class="ct-cards">
                @php
                    $cards = array_filter([
                        $wa ? ['wa', __('Telepon / WhatsApp'), $c['whatsapp'], 'https://wa.me/'.$wa, __('Chat di WhatsApp'), __('Salin nomor'),
                            '<path d="M4 20l1.3-3.9A8 8 0 1112 20a8 8 0 01-4.1-1.1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.6-2.3-1-1 1a5 5 0 01-2.6-2.6l1-1-1-2.3z"/>'] : null,
                        $email ? ['mail', 'Email', $email, 'mailto:'.$email, __('Kirim email'), __('Salin email'),
                            '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M4 7l8 6 8-6"/>'] : null,
                        $address ? ['map', __('Alamat'), $address, 'https://www.google.com/maps/search/?api=1&query='.urlencode($address), __('Buka di Google Maps'), __('Salin alamat'),
                            '<path d="M12 21s7-6.2 7-11.5A7 7 0 105 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>'] : null,
                    ]);
                @endphp
                @foreach ($cards as [$type, $label, $value, $url, $action, $copy, $icon])
                    <div class="ct-card ct-{{ $type }}">
                        <i class="ct-ic" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $icon !!}</svg></i>
                        <div class="ct-body"><h3>{{ $label }}</h3><p>{{ $value }}</p>
                            <a class="ct-go" href="{{ $url }}" @if ($type !== 'mail') target="_blank" rel="noopener" @endif>{{ $action }} <span aria-hidden="true">→</span></a>
                        </div>
                        <button type="button" class="ct-copy" data-copy="{{ $value }}" data-done="{{ __('Tersalin') }}" aria-label="{{ $copy }}" title="{{ $copy }}" hidden><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 012-2h9"/></svg><span role="status"></span></button>
                    </div>
                @endforeach
            </div>
        </section>
        <script>
            (function () {
                // Copy buttons stay hidden where the browser cannot copy (no HTTPS, old browser).
                if (!navigator.clipboard) return;
                document.querySelectorAll('#kontak .ct-copy').forEach(function (b) {
                    b.hidden = false;
                    b.addEventListener('click', function () {
                        navigator.clipboard.writeText(b.dataset.copy).then(function () {
                            var s = b.querySelector('span'); s.textContent = b.dataset.done;
                            setTimeout(function () { s.textContent = ''; }, 1800);
                        });
                    });
                });
                // Soft light that follows the pointer.
                document.querySelectorAll('#kontak .ct-card').forEach(function (c) {
                    c.addEventListener('pointermove', function (e) {
                        var r = c.getBoundingClientRect();
                        c.style.setProperty('--x', (e.clientX - r.left) + 'px'); c.style.setProperty('--y', (e.clientY - r.top) + 'px');
                    });
                });
            })();
        </script>
    @endif
</main>

@include('partials.release-dialogs')
@include('partials.landing-footer', ['base' => ''])
</body>
</html>
