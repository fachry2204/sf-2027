@extends('layouts.app')
@section('title')
    Update Profile
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between mb-5">
        <h4 class="mb-0 fs-2">{{ __('Update Profile') }}</h4>
    </div>
@endsection
@section('content')
    <div class="alert alert-warning">
        <h5 class="fw-bold">{{ __('Your registration needs these updates before we can verify you:') }}</h5>
        <ul class="mb-1">
            @php
                $catalog = config('profile-revision.items');
                $revisionItems = collect($user->profile->revision_items ?? [])->map(fn ($k) => $catalog[$k] ?? $k);
            @endphp
            @foreach ($revisionItems as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
        @if ($user->profile->reason)
            <p class="mb-2">{{ $user->profile->reason }}</p>
        @endif
        <p class="mb-0">{{ __('Update the fields below, then submit for re-review.') }}</p>

        <div class="d-flex mt-4">
            <button type="button" class="btn btn-primary ms-auto" data-bs-toggle="modal" data-bs-target="#resubmit-modal">{{ __('Submit for Re-review') }}</button>
        </div>
    </div>

    <form action="{{ route('profile.resubmit') }}" method="POST" id="resubmit-form" class="d-none">
        @csrf
    </form>

    <div class="modal fade" id="resubmit-modal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-bottom-0 py-2">
                    <h5 class="modal-title">{{ __('Submit for Re-review') }}</h5>
                    <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                        <i class="material-icons-outlined">close</i>
                    </a>
                </div>
                <div class="modal-body">
                    <p class="mb-0">{{ __('Are you sure you want to submit your updated profile for re-review? Our team will re-verify your data.') }}</p>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-primary" form="resubmit-form">{{ __('Submit') }}</button>
                </div>
            </div>
        </div>
    </div>

    @include('components.profile', [
        'user'                      => $user,
        'type'                      => 'customer',
        'profileupdate'             => 'profile.update',
        'profileidentityupdate'     => 'profile.identity.update',
        'profileidentitydelete'     => null,
        'required'                  => $required
    ])

    
@endsection