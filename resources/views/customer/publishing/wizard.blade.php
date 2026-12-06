@extends('layouts.app')
@section('title', isset($publishing) && $publishing->id ? __('Edit Publishing') : __('Create Publishing'))

@push('css')
    {{-- Lobibox is loaded per page, not by the layout. The React client calls it
         through shared/lib/toast.ts and falls back to console without it. --}}
    <link href="{{ URL::asset('build/plugins/notifications/css/lobibox.css') }}" rel="stylesheet">
    <link href="{{ URL::asset('css/sf-wizard.css') }}?v={{ filemtime(public_path('css/sf-wizard.css')) }}" rel="stylesheet">
    <link href="{{ URL::asset('css/sf-publishing-wizard.css') }}?v={{ filemtime(public_path('css/sf-publishing-wizard.css')) }}" rel="stylesheet">
@endpush

@section('content')
    <div class="sf-wz sf-pw">
        <div id="react-root" data-app="publishing" data-id="{{ $publishing->id ?? '' }}"></div>
    </div>
@endsection

@push('script')
    <script src="{{ URL::asset('build/plugins/notifications/js/lobibox.js') }}"></script>
    @viteReactRefresh
    @vite('resources/react/main.tsx')
@endpush
