@extends('layouts.app')
@section('title', isset($publishing) && $publishing->id ? __('Edit Publishing') : __('Create Publishing'))

@push('css')
    {{-- Lobibox is loaded per page, not by the layout. --}}
    <link href="{{ URL::asset('build/plugins/notifications/css/lobibox.css') }}" rel="stylesheet">
@endpush

@section('content')
    {{-- data-app picks which endpoint group the client calls. Forging
         "publishing-admin" here is harmless: every /v2/session/admin/* route is
         gated by can: middleware, so a non-admin gets 403 and an empty wizard.
         Capabilities still come only from the server payload. --}}
    <div id="react-root" data-app="publishing-admin" data-id="{{ $publishing->id ?? '' }}"></div>
@endsection

@push('script')
    <script src="{{ URL::asset('build/plugins/notifications/js/lobibox.js') }}"></script>
    @viteReactRefresh
    @vite('resources/react/main.tsx')
@endpush
