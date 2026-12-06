@extends('layouts.app')
@section('title')
{{ __('Edit Announcement') }}
@endsection
@section('content')
    @include('admin.announcement._form', ['announcement' => $announcement])
@endsection
