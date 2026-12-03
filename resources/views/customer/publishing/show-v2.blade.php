@extends('layouts.app')
@section('title')
{{ __('View Publishing Request') }}
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('v2.publishing.index') }}">{{ __('My Publishing Requests') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page"></li>
                </ol>
            </nav>
            <h4 class="mb-0 font-weight-bold fs-2">{{ __('View Publishing Request') }}</h4>
        </div>

        <div class="d-flex flex-row gap-2">
            @if ($publishing->status == 'pending')
                <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#cancel-modal">{{ __('Cancel Publishing') }}</button>
            @endif
        </div>
    </div>
    <div class="mb-3">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <span class="text-muted">{{ __('by :name', ['name' => $publishing->requestor->full_name]) }}</span>

            @include('components.badge-publishing', ['status' => $publishing->status])

            @if($publishing->status == 'pending')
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
    @if($publishing->status == 'rejected')
        <div class="alert alert-danger" role="alert">
            @if($publishing->rejectorid)
                <div>{{ __('This publishing contract has been rejected by :name (:email).', ['name' => $publishing->rejector->full_name, 'email' => $publishing->rejector->email]) }}</div>
            @else
                <div>{{ __('This publishing contract has been rejected.') }}</div>
            @endif
            <div>{{ __('Reason:') }}</div>
            <div class="mx-2"><i>{{ $publishing->reason }}</i></div>
        </div>
    @endif

    <div class="card rounded-4">
        <div class="card-body p-4">
            @include('v2.publishing.partials.details', ['publishing' => $publishing])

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

    @if(in_array($publishing->status, ['rejected', 'expired']))
        <div class="mb-3">
            <a href="{{ route('v2.publishing.edit', $publishing->id) }}" class="btn btn-primary btn-sm">{{ __('Revise and resubmit') }}</a>
        </div>
    @endif
    
    {{-- The requester sees the split sheet only once this request has established
         it. While one is in flight its songwriter list lives in the signing
         attempt below, so there are never two lists to tell apart. --}}
    {{-- allowSignOnBehalf stays at its default false: the signing-page link that
         used to appear here was gated on the viewer's permission, not the route,
         so any staff member viewing their OWN request saw a staff control. --}}
    @include('v2.publishing.partials.signing-rounds', [
        'sheet' => $publishing->splitSheet,
        'rounds' => $publishing->rounds,
        'showSignatures' => false,
        'showSheetReference' => $publishing->status === 'completed',
        'resendRoute' => 'v2.publishing.signee.resend',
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
    <!-- Modal -->
    <div class="modal fade" id="cancel-modal" tabindex="-1" aria-labelledby="cancel-modal-label" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cancel-modal-label">{{ __('Cancel Publishing') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body">
                    {{ __('Are you sure you want to cancel this publishing request? All the signee will be notified upon cancellation.') }}
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <form action="{{ route('v2.publishing.cancel', ['id' => $publishing->id]) }}" method="POST">
                        @csrf
                        @method('PUT')
                        <button type="submit" class="btn btn-danger">{{ __('Cancel Publishing') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endpush
@push('css')
@endpush
@push('script')
@endpush
