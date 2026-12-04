@extends('layouts.app')
@section('title', isset($release) && $release->id ? __('Edit Release') : __('Create Release'))

@push('css')
    {{-- Lobibox is loaded per page, not by the layout. The React client calls it
         through shared/lib/toast.ts and falls back to console without it. --}}
    <link href="{{ URL::asset('build/plugins/notifications/css/lobibox.css') }}" rel="stylesheet">
    <link href="{{ URL::asset('css/sf-wizard.css') }}?v={{ filemtime(public_path('css/sf-wizard.css')) }}" rel="stylesheet">
@endpush

@section('content')
    <div id="react-root" data-app="release" data-id="{{ $release->id ?? '' }}"></div>
@endsection

@push('script')
    <script src="{{ URL::asset('build/plugins/notifications/js/lobibox.js') }}"></script>
    @viteReactRefresh
    @vite('resources/react/main.tsx')
@endpush
