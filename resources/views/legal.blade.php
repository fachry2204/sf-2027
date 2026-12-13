<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    @include('partials.landing-seo', ['noindex' => false])
    <meta name="theme-color" content="#0a0809">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/sf-landing.css') }}?v={{ filemtime(public_path('css/sf-landing.css')) }}" rel="stylesheet">
</head>
<body>
<div class="glow glow-red" aria-hidden="true"></div>
<div class="glow glow-orange" aria-hidden="true"></div>

@include('partials.landing-header', ['base' => url('/'), 'current' => ''])

<main id="konten" class="wrap legal-page">
    <h1>{{ $heading }}</h1>
    <article class="legal-doc">
        @include("partials.legal.{$doc}")
    </article>
</main>

@include('partials.landing-footer', ['base' => url('/')])
</body>
</html>
