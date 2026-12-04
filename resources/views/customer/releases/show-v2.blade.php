@extends('layouts.app')
@section('title')
{{ __('View Release') }}
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('releases.index') }}">{{ __('My Releases') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page"></li>
                </ol>
            </nav>
            <h4 class="mb-0 font-weight-bold fs-2">{{ __('Release Detail') }}</h4>
        </div>
    </div>
    <div class="mb-5"></div>
@endsection
@section('content')

    @if ( $release->status == 'pending' )
        <div class="alert alert-warning">
            <div class="d-flex align-items-center">
                <div class="ms-3">
                    <p>
                        {{ __('This release is in verification process. You will be notified once there is an update.') }}
                    </p>
                </div>
            </div>
        </div>
    @elseif( $release->status == 'rejected' )
        <div class="alert alert-danger">
            <div class="d-flex align-items-center">
                <div class="ms-3">
                    {{ __('Your release is rejected by an admin. Please make necessary changes and submit revision by clicking the edit button below. If no revision is submitted in the next 7 days, this release will be deleted.') }}
                    <div class="d-flex">
                        <a href="{{ route('v2.release.edit', $release->id) }}" class="btn btn-outline-primary ms-auto">{{ __('Edit Release') }}</a>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @include('v2.releases.partials.release', ['splitSheets' => $splitSheets])
@endsection
