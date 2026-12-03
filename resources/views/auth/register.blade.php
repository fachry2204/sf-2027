@extends('layouts.guest')
@section('title', 'Daftar')
@section('content')
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    <div data-vue-register="{{ json_encode([
        'action' => route('register'),
        'checkUrl' => route('register.check-identity'),
        'csrf' => csrf_token(),
        'loginUrl' => route('login'),
        'pendingUrl' => route('pending'),
        'termsUrl' => route('register.tnc'),
        'logoUrl' => asset('build/images/logo-soundfresh-full-white.webp'),
        'studioUrl' => asset('images/soundfresh-login-bg.webp'),
        'countries' => Monarobase\CountryList\CountryListFacade::getList(),
    ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}"></div>
@endsection
