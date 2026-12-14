<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="dark">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | SoundFresh</title>
    {{-- Link preview when a sign-in or sign-up link is shared. No og:url: these links can carry private tokens. --}}
    <meta name="description" content="Rilis lagu ke Spotify, Apple Music, YouTube Music, dan TikTok, plus publishing musik.">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="SoundFresh">
    <meta property="og:title" content="SoundFresh | Aggregator Musik Gratis Indonesia">
    <meta property="og:description" content="Rilis lagu ke Spotify, Apple Music, YouTube Music, dan TikTok, plus publishing musik.">
    <meta property="og:image" content="{{ asset('images/og-share.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ URL::asset('favicon.ico') }}" type="image/png">

    @include('layouts.head-css')
    @vite('resources/js/soundfresh.js')
</head>

<body class="{{ isset($bodyClass) ? $bodyClass : '' }}">
    @include('layouts.locale-toggle', ['floating' => true])

    @yield('content')

    @stack('modals')

    @include('layouts.common-scripts')
    
</body>

</html>
