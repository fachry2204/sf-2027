@extends('layouts.app')
@section('title')
{{ __('View Publishing Request') }}
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('v2.admin.publishing.index') }}">{{ __('All Publishing') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page"></li>
                </ol>
            </nav>
            <h4 class="mb-0 font-weight-bold fs-2">{{ __('View Publishing Request') }}</h4>
        </div>

        <div class="d-flex flex-row gap-2">
            @can('edit-publishing')
                <a href="{{ route('v2.admin.publishing.edit', $publishing->id) }}" class="btn btn-sm btn-outline-primary my-1">{{ __('Edit Publishing') }}</a>
            @endcan
            @can('delete-publishing')
                <button type="button" class="btn btn-sm btn-outline-danger my-1" data-bs-toggle="modal" data-bs-target="#delete-publishing-modal">{{ __('Delete') }}</button>
            @endcan
            @can('manage-publishing-status')
                @if($publishing->status === 'review')
                    {{-- Switch and the review stages stay review-only: both only make
                         sense once every songwriter has signed. --}}
                    @php $nextSync = $publishing->sync_license_type === 'non-exclusive' ? 'exclusive' : 'non-exclusive'; @endphp
                    <span class="d-inline-block" @if($syncLocked) tabindex="0" title="{{ __('Locked: this requester has an approved request') }}" @endif>
                        <button type="button" class="btn btn-sm btn-outline-primary my-1" data-bs-toggle="modal" data-bs-target="#sync-modal" @disabled($syncLocked)>
                            {{ $nextSync === 'exclusive' ? __('Switch to Exclusive') : __('Switch to Non-Exclusive') }}
                        </button>
                    </span>
                    {{-- Admin-only stages: review -> process_upload -> uploading -> completed.
                         The customer keeps seeing "Under Review" throughout. --}}
                    @if($publishing->review_stage === null)
                        <button type="button" class="btn btn-sm btn-primary my-1" data-bs-toggle="modal" data-bs-target="#process-upload-modal">{{ __('Process Upload') }}</button>
                    @elseif($publishing->review_stage === 'process_upload')
                        {{-- Reversible with Back to Process Upload, so no confirm. --}}
                        <form method="POST" action="{{ route('v2.admin.publishing.start_uploading', $publishing->id) }}" class="d-inline">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="btn btn-sm btn-primary my-1">{{ __('Start Uploading') }}</button>
                        </form>
                    @elseif($publishing->review_stage === 'uploading')
                        <form method="POST" action="{{ route('v2.admin.publishing.back_to_process_upload', $publishing->id) }}" class="d-inline">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="btn btn-sm btn-outline-secondary my-1">{{ __('Back to Process Upload') }}</button>
                        </form>
                        <button type="button" class="btn btn-sm btn-success my-1" data-bs-toggle="modal" data-bs-target="#complete-modal">{{ __('Enter Code') }}</button>
                    @endif
                @endif

                {{-- Reject is available at any state except completed. Rejecting also
                     releases the split sheet, which is how a sheet held by an open
                     signing round becomes amendable. --}}
                @if($publishing->status !== 'completed')
                    <button type="button" class="btn btn-sm btn-outline-danger my-1" data-bs-toggle="modal" data-bs-target="#reject-modal">{{ __('Reject') }}</button>
                @endif
            @endcan
        </div>
    </div>
    <div class="mb-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <span class="text-muted">{{ __('by :name', ['name' => $publishing->requestor->full_name]) }}</span>

            @if($publishing->status === 'draft')
                <span class="badge bg-secondary">{{ __('Draft') }}</span>
            @elseif($publishing->status === 'pending')
                <span class="badge bg-warning text-dark">{{ __('Pending') }}</span>
            @elseif($publishing->status === 'review')
                <span class="badge bg-warning text-dark">{{ __('Under Review') }}</span>
                @if($publishing->review_stage === 'process_upload')
                    <span class="badge bg-info text-dark">{{ __('Process Upload') }}</span>
                @elseif($publishing->review_stage === 'uploading')
                    <span class="badge bg-info text-dark">{{ __('Uploading') }}</span>
                @endif
            @elseif($publishing->status === 'rejected')
                <span class="badge bg-danger text-light">{{ __('Rejected') }}</span>
            @elseif($publishing->status === 'completed')
                <span class="badge bg-success text-light">{{ __('Completed') }}</span>
            @elseif($publishing->status === 'expired')
                <span class="badge bg-secondary">{{ __('Expired') }}</span>
            @elseif($publishing->status === 'cancelled')
                <span class="badge bg-secondary">{{ __('Cancelled') }}</span>
            @else
                <span class="badge bg-secondary">{{ ucfirst($publishing->status) }}</span>
            @endif

            @if($publishing->status === 'pending')
                <span class="badge bg-grd-royal">{{ __('Due by :date', ['date' => \Carbon\Carbon::parse($publishing->due_date)->translatedFormat('j F Y')]) }}</span>
            @elseif($publishing->finished_at)
                <span class="badge bg-grd-royal">{{ __('Finished on :date', ['date' => \Carbon\Carbon::parse($publishing->finished_at)->translatedFormat('j F Y')]) }}</span>
            @endif
        </div>
        <div class="text-muted small mt-2">
            <span class="material-icons-outlined align-middle" style="font-size: 14px;">schedule</span>
            {{ __('Created :ago (:date)', ['ago' => \Carbon\Carbon::parse($publishing->created_at)->diffForHumans(), 'date' => \Carbon\Carbon::parse($publishing->created_at)->translatedFormat('j F Y, H:i')]) }}
        </div>
    </div>
@endsection
@section('content')
    @if($publishing->status === 'rejected')
        <div class="alert alert-danger" role="alert">
            <div>{{ __('This publishing request has been rejected.') }}</div>
            <div>{{ __('Reason:') }}</div>
            <div class="mx-2"><i>{{ $publishing->reason }}</i></div>
        </div>
    @endif

    {{-- Opening a signing round is a deliberate action, never a side effect of
         saving — a staff edit must not re-notify every songwriter. Reopening
         closes the live round, so the old signing links stop working. --}}
    @can('manage-publishing-status')
        @php $openRound = $publishing->rounds->firstWhere('status', 'open'); @endphp
        @if(in_array($publishing->status, ['draft', 'rejected', 'expired', 'pending'], true))
            <form method="POST" action="{{ route('v2.admin.publishing.start_signing', $publishing->id) }}"
                  class="mb-3"
                  onsubmit="return confirm(@js($openRound
                      ? __('This closes the current signing round and emails all songwriters a new link. Signatures already collected in this round are discarded. Continue?')
                      : __('This emails every songwriter a signing link. Continue?')))">
                @csrf
                @method('PUT')
                <button type="submit" class="btn btn-sm btn-outline-primary">
                    <span class="material-icons-outlined align-middle" style="font-size:16px">draw</span>
                    {{ $openRound ? __('Restart signing') : __('Start signing') }}
                </button>
            </form>
        @endif
    @endcan

    {{-- Admin-only. Kept across reject/resubmit so a revision is prefilled. --}}
    @if(filled($publishing->publisher_code))
        <div class="card rounded-4">
            <div class="card-body p-4">
                <h6 class="fw-bold mb-3">{{ __('Publisher Upload') }} <span class="badge bg-secondary align-middle">{{ __('Admin only') }}</span></h6>
                <div class="text-muted small">{{ __('Publisher Code') }}</div>
                <div>{{ $publishing->publisher_code }}</div>
            </div>
        </div>
    @endif

    <div class="card rounded-4">
        <div class="card-body p-4">
            @include('v2.publishing.partials.details', [ 'publishing' => $publishing, 'showSyncLicense' => true, ])

            <div class="mt-4">
                <div class="form-check">
                    <input type="checkbox" class="form-check-input" name="accept_terms" id="accept_terms" @if($publishing->accept_terms) checked @endif disabled>
                    <label class="form-check-label" for="accept_terms">
                        @include('v2.publishing.partials.post-term-clause').
                    </label>
                </div>
            </div>
        </div>
    </div>

    @php
        // An amendment changes what pays out; the round below still shows what was
        // signed. Saying so is the difference between an audit trail and a
        // contradiction.
        //
        // The newest row of EITHER kind decides. A sheet can be amended while still
        // `ready` and signed afterwards, leaving an amendment row older than the
        // establishment row — there the signed roster is current, and warning anyway
        // would put a false claim about money on a page staff are meant to trust.
        $latest = $publishing->splitSheet
            ? \App\V2\Domains\Publishing\Models\SplitSheetEstablishment::query()
                ->where('split_sheet_id', $publishing->splitSheet->id)
                ->latest('id')
                ->first()
            : null;

        $amendment = $latest?->kind === 'amended' ? $latest : null;
    @endphp
    @if($amendment)
        <div class="alert alert-warning">
            <strong class="d-block">{{ __('Split sheet amended :date', ['date' => $amendment->established_at->translatedFormat('j F Y')]) }}</strong>
            {{ __('The current split differs from what was signed below.') }}
            @if($amendment->reason)<span class="d-block fst-italic mt-1">{{ $amendment->reason }}</span>@endif
        </div>
    @endif

    @include('v2.publishing.partials.signing-rounds', [
        'sheet' => $publishing->splitSheet,
        'rounds' => $publishing->rounds,
        'showSignatures' => true,
        'showSheetReference' => true,
        'allowSignOnBehalf' => true,
        'resendRoute' => 'v2.admin.publishing.signee.resend',
        'signatures' => $signatures,
    ])

    {{-- A raw status write opens no signing round, and a request reusing an
         established sheet opens none either. When there is no round, render the
         sheet's members (established) or the roster saved on the request. --}}
    @if($publishing->rounds->isEmpty())
        @php
            $establishedSheet = $publishing->splitSheet && $publishing->splitSheet->state === 'established';
            $temporaryWriters = $establishedSheet
                ? $publishing->splitSheet->members->map(fn ($m) => [
                    'name' => $m->name, 'email' => $m->email, 'role' => $m->role, 'share' => (float) $m->share,
                ])->all()
                : (json_decode($publishing->songwriters ?? '[]', true) ?: []);
        @endphp
        @if(! empty($temporaryWriters))
            @include('v2.publishing.partials.temporary-roster', ['writers' => $temporaryWriters])
        @endif
    @endif

    @include('v2.publishing.partials.history', ['publishing' => $publishing])
@endsection
@push('modals')
    @can('delete-publishing')
        <div class="modal fade" id="delete-publishing-modal">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Delete Publishing') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <form action="{{ route('v2.admin.publishing.destroy', $publishing->id) }}" method="POST" id="delete-publishing-form">
                            @csrf
                            @method('DELETE')
                            <p class="mb-0">{{ __('Are you sure you want to delete this publishing request? This action cannot be undone, and all songwriter entries on this request will be removed.') }}</p>
                        </form>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-danger" form="delete-publishing-form">{{ __('Delete') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    {{-- Reject is offered at any state except completed, so its modal lives
         outside the review-only block that approve and the sync switch share. --}}
    @if($publishing->status !== 'completed')
        <div class="modal fade" id="reject-modal">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Reject Publishing') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <form action="{{ route('v2.admin.publishing.reject', $publishing->id) }}" method="POST" id="reject-form">
                            @csrf
                            @method('PUT')
                            <p>{{ __('Are you sure you want to reject this publishing request?') }}</p>
                            @if($publishing->splitSheet?->lock_reason)
                                <p class="small text-muted">
                                    {{ __('This also releases split sheet :number, so it can be amended. Songwriters who have not signed will lose their signing links.', ['number' => $publishing->splitSheet->internal_number]) }}
                                </p>
                            @endif
                            <textarea class="form-control" name="reason" rows="3" placeholder="{{ __('Provide your reason to the requester') }}" required></textarea>
                        </form>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-danger" form="reject-form">{{ __('Reject') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($publishing->status === 'review')
        {{-- Errors from these steps show in the layout's alert; no modal reopens. --}}
        @if($publishing->review_stage === null)
            <div class="modal fade" id="process-upload-modal">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header border-bottom-0 py-2">
                            <h5 class="modal-title">{{ __('Process Upload') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <form action="{{ route('v2.admin.publishing.process_upload', $publishing->id) }}" method="POST" id="process-upload-form">
                                @csrf
                                @method('PUT')
                                <p class="mb-0">{{ __('Start processing the upload for this request? The requester still sees it as under review.') }}</p>
                            </form>
                        </div>
                        <div class="modal-footer border-top-0">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-primary" form="process-upload-form">{{ __('Process Upload') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        @elseif($publishing->review_stage === 'uploading')
            <div class="modal fade" id="complete-modal">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header border-bottom-0 py-2">
                            <h5 class="modal-title">{{ __('Enter Publisher Code') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <form action="{{ route('v2.admin.publishing.complete', $publishing->id) }}" method="POST" id="complete-form">
                                @csrf
                                @method('PUT')
                                <label class="form-label" for="publisher_code">{{ __('Publisher Code') }}</label>
                                <input type="text" class="form-control" name="publisher_code" id="publisher_code" maxlength="255" required
                                       value="{{ old('publisher_code', $publishing->publisher_code) }}">
                                @if(filled($publishing->publisher_code) && old('publisher_code') === null)
                                    <div class="form-text">{{ __('From a previous submission. Confirm it before completing.') }}</div>
                                @endif
                                <p class="mt-3 mb-0">{{ __('Completing approves this request. The signed songwriter list becomes the established split sheet and can no longer be changed.') }}</p>
                            </form>
                        </div>
                        <div class="modal-footer border-top-0">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-success" form="complete-form">{{ __('Complete') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @unless($syncLocked)
            @php $nextSync = $publishing->sync_license_type === 'non-exclusive' ? 'exclusive' : 'non-exclusive'; @endphp
            <div class="modal fade" id="sync-modal">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header border-bottom-0">
                            <h5 class="modal-title">{{ __('Switch synchronization licensing') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <form action="{{ route('admin.publishing.sync_license', $publishing->id) }}" method="POST" id="sync-form">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="sync_license_type" value="{{ $nextSync }}">
                                {{-- i18n: split around <strong> --}}
                                <p class="mb-0">{{ __('Switch this requester to') }} <strong>{{ $nextSync === 'exclusive' ? __('Exclusive') : __('Non-Exclusive') }}</strong>{{ __('? This also updates their profile and all their other requests that are not approved or cancelled.') }}</p>
                            </form>
                        </div>
                        <div class="modal-footer border-top-0">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-primary" form="sync-form">{{ __('Switch') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        @endunless
    @endif
@endpush
