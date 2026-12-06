@extends('layouts.app')
@section('title')
{{ __('Create Announcement') }}
@endsection
@section('content')
    @include('admin.announcement._form')
@endsection
