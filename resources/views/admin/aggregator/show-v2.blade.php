@extends('layouts.app')
@section('title')
    {{ __('View Release') }}
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('v2.admin.release.index') }}">{{ __('All Releases') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page"></li>
                </ol>
            </nav>
            <h4 class="mb-0 font-weight-bold fs-2">{{ __('Release Detail') }}</h4>
        </div>

        <div class="d-flex flex-row gap-2">
            @can('edit-releases')
                <a href="{{ route('v2.admin.release.edit', $release->id) }}" class="btn btn-sm btn-outline-primary">{{ __('Edit Release') }}</a>
            @endcan
            @can('manage-releases-status')

                {{-- For wide viewport --}}
                @if(in_array($release->status, ['pending', 'revision', 'review', 'uploading']))
                    <button type="button" class="d-none d-md-block btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#reject-modal">{{ __('Reject Release') }}</button>
                @endif

                @if($release->status == 'revision')
                    <button type="button" class="d-none d-md-block btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#accept-modal">{{ __('Accept Revision') }}</button>
                @elseif($release->status == 'pending')
                    <button type="button" class="d-none d-md-block btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#review-modal">{{ __('Review Release') }}</button>
                @elseif($release->status == 'review')
                    <button type="button" class="d-none d-md-block btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#uploading-modal">{{ __('Upload Release') }}</button>
                @elseif($release->status == 'uploading')
                    <button type="button" class="d-none d-md-block btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#verify-modal">{{ __('Verify Release') }}</button>
                @endif

                {{-- For narrow viewport --}}
                @if(in_array($release->status, ['pending', 'revision', 'review', 'uploading']))
                <div class="d-md-none btn-group ms-auto">
                    @if($release->status == 'revision')
                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#accept-modal">{{ __('Accept Revision') }}</button>
                    @elseif($release->status == 'pending')
                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#review-modal">{{ __('Review Release') }}</button>
                    @elseif($release->status == 'review')
                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#uploading-modal">{{ __('Upload Release') }}</button>
                    @elseif($release->status == 'uploading')
                        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#verify-modal">{{ __('Verify Release') }}</button>
                    @endif

                    <button type="button" class="btn btn-sm btn-outline-success split-bg-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="visually-hidden">{{ __('Toggle Dropdown') }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right dropdown-menu-lg-end" style="">
                        <button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#reject-modal">{{ __('Reject Release') }}</button>
                    </div>
                </div>
                @endif
            @endcan
        </div>
    </div>
    <div class="mb-5">
        <span style="vertical-align: middle">{{ __('by :name', ['name' => $release->profile->firstname . ' ' . $release->profile->lastname]) }}</span>@if($release->aggregator) <span
            class="badge bg-primary">{{ $release->aggregator }}</span>@endif
    </div>
@endsection
@section('content')

    {{-- Release component --}}
    {{-- v2: songwriters come from the split sheet, not the track's own JSON. --}}
    @include('v2.releases.partials.release', ['type' => 'admin', 'canDownload' => auth()->user()->can('download-release-files'), 'splitSheets' => $splitSheets])

    {{-- Offcanvas display button --}}
    {{-- <button class="btn btn-grd btn-grd-primary position-fixed bottom-0 end-0 m-3 d-flex align-items-center gap-2"
        type="button" data-bs-toggle="offcanvas" data-bs-target="#staticBackdrop">
        <i class="material-icons-outlined">help</i>Help
    </button> --}}


@endsection
@push('modals')
    @if(in_array($release->status, ['pending']))
        <div class="modal fade" id="review-modal">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Review Release') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <form id="review-form" action="{{ route('v2.admin.release.review', $release->id) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <p>{{ __('Please select an aggregator to review this release:') }}</p>
                            <select class="form-select" name="aggregator" id="aggregator">
                                <option value="">{{ __('-- Unassigned --') }}</option>
                                <option value="Believe" @if($release->aggregator == 'Believe') selected @endif>{{ __('Believe') }}</option>
                                <option value="SoundOn" @if($release->aggregator == 'SoundOn') selected @endif>{{ __('SoundOn') }}</option>
                                <option value="Lokamusik" @if($release->aggregator == 'Lokamusik') selected @endif>{{ __('Lokamusik') }}</option>
                            </select>
                        </form>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-success" form="review-form">{{ __('Review Release') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if(in_array($release->status, ['pending', 'revision', 'review', 'uploading']))
        <div class="modal fade" id="reject-modal">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Reject Release') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <form action="{{ route('v2.admin.release.reject', $release->id) }}" method="POST" id="reject-form">
                            @csrf
                            @method('PUT')
                            <p>{{ __('Are you sure you want to reject this release? Rejecting release let the user submit revision within 5 days.') }}</p>
                            <textarea class="form-control" name="reason" id="" cols="30" rows="3"
                                placeholder="{{ __('Provide your message to the user') }}" required></textarea>
                        </form>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-danger" form="reject-form">{{ __('Reject Release') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($release->status == 'revision')
        <div class="modal fade" id="accept-modal">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Accept Revision') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <form action="{{ route('v2.admin.release.accept', $release->id) }}" method="POST" id="accept-form">
                            @csrf
                            @method('PUT')
                            {{-- i18n: split around the status badge --}}
                            <p>{{ __('Accept revision and set status to') }} @include('components.badge-release', ['status' => $release->previous_rejected_status ?? 'pending'])?</p>
                        </form>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-success" form="accept-form">{{ __('Accept Revision') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($release->status == 'review')
        <div class="modal fade" id="uploading-modal">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Publish Release') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <form action="{{ route('v2.admin.release.uploading', $release->id) }}" method="POST" id="uploading-form">
                            @csrf
                            @method('PUT')
                            <p>{{ __('Set release status to uploading?') }}</p>
                        </form>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-success" form="uploading-form">{{ __('Upload Release') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($release->status == 'uploading')
        <div class="modal fade" id="verify-modal">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Publish Release') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <form action="{{ route('v2.admin.release.verify', $release->id) }}" method="POST" id="verify-form">
                            @csrf
                            @method('PUT')
                            <p>{{ __('Before you can verify this release, please make sure that the release UPC and tracks ISRCs are correct.') }}</p>
                            <div class="form-group mb-3">
                                <label for="upc" class="form-label">UPC</label>
                                <input type="text" name="upc" id="upc" class="form-control" value="{{ $release->upc }}"
                                    required>
                            </div>
                            @foreach($release->tracks as $index => $track)
                                <div class="form-group mb-3">
                                    <label for="isrc-{{ $track->id }}" class="form-label">{{ __('Track :position ISRC - :title', ['position' => $index + 1, 'title' => $track->title]) }}</label>
                                    <input type="text" name="isrc[{{ $track->id }}]" id="isrc-{{ $track->id }}" class="form-control"
                                        value="{{ $track->isrc }}" required>
                                </div>
                            @endforeach
                        </form>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-success" form="verify-form">{{ __('Verify Release') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endpush
@section('offcanvas-title')
    <h5 class="mb-0">{{ __('Release Help') }}</h5>
@endsection

@section('offcanvas-content')
    <p>{{ __('In this page, you can view the details of a release, such as the title, artist name, and track list. You can also edit and/or change the status of the release.') }}</p>
    <p>{{ __('Below you can see the status of the release and the description of each status.') }}</p>
    <table class="table table-bordered">
        <thead>
            <th>{{ __('Status') }}</th>
            <th>{{ __('Description') }}</th>
        </thead>
        <tbody>
            <tr>
                <td>@include('components.badge-release', ['status' => 'draft'])</td>
                <td>
                    <p>{{ __('The release is still in draft.') }}</p>
                </td>
            </tr>
            <tr>
                <td>@include('components.badge-release', ['status' => 'pending'])</td>
                <td>
                    <p>{{ __('Pending verification from the admin.') }}</p>
                </td>
            </tr>
            <tr>
                <td>@include('components.badge-release', ['status' => 'review'])</td>
                <td>
                    <p>{{ __('The release is being reviewed by the admin.') }}</p>
                </td>
            </tr>
            <tr>
                <td>@include('components.badge-release', ['status' => 'released'])</td>
                <td>
                    <p>{{ __('The release has been released to the public.') }}</p>
                    <p>{{ __('Admin have to input UPC and individual ISRCs for each track.') }}</p>
                    <p>{{ __('When the release is published, the user can no longer edit the release.') }}</p>
                </td>
            </tr>
            <tr>
                <td>@include('components.badge-release', ['status' => 'rejected'])</td>
                <td>
                    <p>{{ __('The release has been rejected by the admin. The user has 5 days to edit and resubmit the release.') }}</p>
                    <p>{{ __('Resubmitted release will have the status of pending, and the process will repeat until the release is approved and published.') }}</p>
                </td>
            </tr>
        </tbody>
    </table>
@endsection