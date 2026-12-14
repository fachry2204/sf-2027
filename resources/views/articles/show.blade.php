@php
    $url = route('articles.show', $article->slug);
    $image = $article->imageUrl();
    $date = ($article->published_at ?? $article->created_at)->locale(app()->getLocale());
    $json = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    $org = ['@type' => 'Organization', 'name' => 'SoundFresh', 'url' => url('/')];
    $share = ['WhatsApp' => 'https://wa.me/?text='.rawurlencode($article->title.' '.$url),
        'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url),
        'X' => 'https://twitter.com/intent/tweet?url='.rawurlencode($url).'&text='.rawurlencode($article->title)];
@endphp
<!doctype html>
<html lang="id">
<head>
    @include('articles._head')
    @include('partials.landing-seo', ['title' => $article->title.' | SoundFresh', 'description' => $article->excerpt,
        'canonical' => $url, 'noindex' => ! $live, 'image' => $image, 'type' => 'article'])
    <meta name="keywords" content="{{ $article->keywords() }}">
    @if ($live)
        <meta property="article:published_time" content="{{ $article->published_at->toIso8601String() }}">
        <meta property="article:modified_time" content="{{ $article->updated_at->toIso8601String() }}">
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'BlogPosting', 'headline' => $article->title, 'description' => $article->excerpt, 'inLanguage' => 'id', 'wordCount' => $article->words(),
                'datePublished' => $article->published_at->toIso8601String(), 'dateModified' => $article->updated_at->toIso8601String(),
                'image' => $image ?? asset('images/og-soundfresh.png'), 'mainEntityOfPage' => $url, 'author' => $org,
                'publisher' => $org + ['logo' => ['@type' => 'ImageObject', 'url' => asset('images/og-soundfresh.png')]]],
            ['@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => __('Beranda'), 'item' => url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => __('Artikel'), 'item' => route('articles.index')],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $article->title, 'item' => $url]]],
        ]], $json) !!}</script>
    @endif
</head>
<body>
<div class="glow glow-red" aria-hidden="true"></div>
<div class="glow glow-orange" aria-hidden="true"></div>
@include('partials.landing-header', ['base' => url('/'), 'current' => 'articles'])
<main id="konten" class="wrap">
    <div class="news">
    <div class="news-main">
        <p class="crumb">
            <a href="{{ url('/') }}">{{ __('Beranda') }}</a> / <a href="{{ route('articles.index') }}">{{ __('Artikel') }}</a>@unless ($live) / {{ __('Draf, belum terbit') }}@endunless
        </p>
        @can('manage-settings')
            <div class="post-tools">
                <a class="btn" href="{{ route('admin.articles.edit', $article) }}">{{ __('Edit artikel') }}</a>
                <form method="POST" action="{{ route('admin.articles.destroy', $article) }}" onsubmit="return confirm(@js(__('Hapus artikel ini? Tidak bisa dikembalikan.')))">
                    @csrf @method('DELETE')
                    <button class="btn">{{ __('Hapus artikel') }}</button>
                </form>
            </div>
        @endcan
        <h1>{{ $article->title }}</h1>
        <p class="lead">{{ $article->excerpt }}</p>
        <div class="byline">
            <span><b>{{ __('Redaksi SoundFresh') }}</b><br><time datetime="{{ $date->toDateString() }}">{{ $date->translatedFormat('l, j F Y') }}</time> · {{ $article->minutes() }} {{ __('menit baca') }}</span>
            <span class="share">
                @foreach ($share as $name => $link)
                    <a href="{{ $link }}" target="_blank" rel="noopener nofollow" aria-label="{{ __('Bagikan ke') }} {{ $name }}">{{ $name }}</a>
                @endforeach
            </span>
        </div>
        @if ($image)<img class="post-cover" src="{{ $image }}" alt="{{ $article->title }}" width="1200" height="630">@endif
        <article class="legal-doc">{!! $article->html() !!}</article>
        {{-- Visitors, plus admins as a preview; members already have an account. --}}
        @if (auth()->guest() || auth()->user()->can('manage-settings'))
            <aside class="join-card" aria-labelledby="join-title">
                <h2 id="join-title">{{ __('Rilis lagumu bersama SoundFresh.ID') }}</h2>
                <p>{{ __('Buat akun gratis, unggah karyamu, dan pantau royaltinya dari satu tempat.') }}</p>
                <ul>
                    <li>{{ __('Distribusi ke Spotify, Apple Music, YouTube Music, dan lainnya') }}</li>
                    <li>{{ __('Publishing musik dan split sheet') }}</li>
                    <li>{{ __('Laporan pemutaran dan royalti') }}</li>
                </ul>
                <div class="join-actions">
                    <a class="btn light" href="{{ route('register') }}">{{ $c['btn_register'] }} <span aria-hidden="true">→</span></a>
                    <a class="join-login" href="{{ route('login') }}">{{ __('Sudah punya akun? Masuk') }}</a>
                </div>
            </aside>
        @endif
    </div>

    <aside class="news-side">
        @if ($latest->isNotEmpty())
            <section>
                <h2>{{ __('Artikel terbaru') }}</h2>
                @foreach ($latest->take(5) as $item)
                    <a class="side-post" href="{{ route('articles.show', $item->slug) }}">
                        @if ($thumb = $item->imageUrl())<img src="{{ $thumb }}" alt="" width="96" height="64" loading="lazy">@endif
                        <span><b>{{ $item->title }}</b><time datetime="{{ $item->published_at->toDateString() }}">{{ $item->published_at->locale(app()->getLocale())->translatedFormat('j F Y') }}</time></span>
                    </a>
                @endforeach
            </section>
        @endif
    </aside>
    </div>

    @if ($latest->isNotEmpty())
        <section class="news-more">
            <h2>{{ __('Baca juga') }}</h2>
            @include('articles._cards', ['articles' => $latest->slice(5)->count() >= 2 ? $latest->slice(5) : $latest->take(2)])
        </section>
    @endif
</main>
@include('partials.landing-footer', ['base' => url('/')])
</body>
</html>
