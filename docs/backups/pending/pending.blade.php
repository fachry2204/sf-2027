@extends('layouts.app')
@section('title')
    Account Pending
@endsection
@section('content')
    <div class="mx-3 mx-lg-0">
        <div class="card my-5 col-xl-9 col-xxl-8 mx-auto rounded-4 overflow-hidden border-3 p-4">
            <div class="row g-4">
                <div class="col-12">
                    <div class="card-body">
                        <div class="d-flex flex-column justify-content-center align-items-center">
                            <h4 class="fw-bold">Account Pending</h4>
                            <p class="mb-0">Your data will be verified by our team as soon as possible.</p>
                            <p>You will be notified via email and WhatsApp if there is any updates.</p>
                            <p class="mb-2">Your account status is now:</p>

                            @php
                                $catalog = config('profile-revision.items');
                                $revisionItems = collect(current_user()->profile->revision_items ?? [])->map(fn ($k) => $catalog[$k] ?? $k);
                                $revisionReason = current_user()->profile->reason;
                            @endphp

                            @if(current_user()->profile)
                                @if (current_user()->profile->status == 'pending')
                                    <span class="badge bg-grd-warning text-dark mb-4">Pending</span>
                                @elseif (current_user()->profile->status == 'needs_revision')
                                    <span class="badge bg-info text-dark mb-4">Needs Revision</span>
                                @elseif (current_user()->profile->status == 'blocked')
                                    <span class="badge bg-grd-danger mb-4">Blocked</span>
                                @endif

                                @if (current_user()->profile->reason && current_user()->profile->status != 'needs_revision')
                                    <p class="fw-bold mb-1">Reason:</p>
                                    <p class="text-danger">{{ current_user()->profile->reason }}</p>
                                @endif
                            @else
                                <span class="badge bg-grd-royal mb-4">Unknown</span>
                            @endif

                            @if (current_user()->profile->status == 'needs_revision')
                                <div class="alert alert-warning text-start w-100 mb-4">
                                    <h5 class="fw-bold">Your registration needs these updates before we can verify you:</h5>
                                    <ul class="mb-2">
                                        @foreach ($revisionItems as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                    @if ($revisionReason)
                                        <p class="mb-2">{{ $revisionReason }}</p>
                                    @endif
                                    <div class="d-flex gap-2 justify-content-center">
                                        <a href="{{ route('profile') }}" class="btn btn-warning">Update Profile</a>
                                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#resubmit-modal">Submit for Re-review</button>
                                    </div>

                                    <form action="{{ route('profile.resubmit') }}" method="POST" id="resubmit-form" class="d-none">
                                        @csrf
                                    </form>

                                    <div class="modal fade" id="resubmit-modal">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header border-bottom-0 py-2">
                                                    <h5 class="modal-title">Submit for Re-review</h5>
                                                    <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                                        <i class="material-icons-outlined">close</i>
                                                    </a>
                                                </div>
                                                <div class="modal-body">
                                                    <p class="mb-0">Are you sure you want to submit your updated profile for re-review? Our team will re-verify your data.</p>
                                                </div>
                                                <div class="modal-footer border-top-0">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" class="btn btn-primary" form="resubmit-form">Submit</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <p class="mt-3">Thank you for your trust in our service!</p>
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-primary mt-4">Back to Login</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection