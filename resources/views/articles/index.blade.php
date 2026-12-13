<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('articles._head')
    @include('partials.landing-seo', ['title' => __('Artikel musik dan publishing').' | SoundFresh',
        'description' => __('Panduan merilis lagu, aggregator musik, dan publishing untuk musisi Indonesia dari SoundFresh.'),
        'canonical' => route('articles.index', $articles->currentPage() > 1 ? ['page' => $articles->currentPage()] : []), 'noindex' => false])
</head>
<body>
<div class="glow glow-red" aria-hidden="true"></div>
<div class="glow glow-orange" aria-hidden="true"></div>
@include('partials.landing-header', ['base' => url('/'), 'current' => 'articles'])
<main id="konten" class="wrap legal-page wide">
    <h1>{{ __('Artikel') }}</h1>
    @if ($articles->isEmpty())
        <p>{{ __('Belum ada artikel.') }}</p>
    @else
        @include('articles._cards', ['articles' => $articles])
        <div class="pager">
            @if ($articles->previousPageUrl())<a class="btn" href="{{ $articles->previousPageUrl() }}">{{ __('Sebelumnya') }}</a>@endif
            @if ($articles->hasMorePages())<a class="btn" href="{{ $articles->nextPageUrl() }}">{{ __('Berikutnya') }}</a>@endif
        </div>
    @endif
</main>
@include('partials.landing-footer', ['base' => url('/')])
</body>
</html>
