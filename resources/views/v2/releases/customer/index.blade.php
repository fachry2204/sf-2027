{{-- v2 listing. Lists every record and links CRUD to the v2 pages; the v1
     listing does the same for the v1 pages. Delete, the DataTables source and
     the exports stay on their shared routes: they are generation-agnostic. --}}
@extends('layouts.app')
@section('title')
    {{ __('Releases') }}
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between mb-5">
        <h4 class="mb-0 fs-2">{{ __('My Releases') }}</h4>
        <div class="btn-group">
            <a href="{{ route('v2.release.create') }}" class="btn btn-primary btn-sm">{{ __('Upload New Release') }}</a>
        </div>
    </div>
@endsection
@section('content')

    <ul class="nav nav-pills mb-4" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link active" data-bs-toggle="pill" href="#tabs-album" role="tab" aria-selected="true">
                <div class="d-flex align-items-center">
                    <div class="tab-icon"><i class="material-icons-outlined me-1">album</i>
                    </div>
                    <div class="tab-title">{{ __('Albums') }}</div>
                </div>
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link" data-bs-toggle="pill" href="#tabs-single" role="tab" aria-selected="false" tabindex="-1">
                <div class="d-flex align-items-center">
                    <div class="tab-icon"><i class="material-icons-outlined me-1">music_note</i>
                    </div>
                    <div class="tab-title">{{ __('Singles') }}</div>
                </div>
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link" data-bs-toggle="pill" href="#tabs-rejected" role="tab" aria-selected="false" tabindex="-1">
                <div class="d-flex align-items-center">
                    <div class="tab-icon"><i class="material-icons-outlined me-1">cancel_presentation</i>
                    </div>
                    <div class="tab-title">{{ __('Rejected') }}</div>
                </div>
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link" data-bs-toggle="pill" href="#tabs-all" role="tab" aria-selected="false" tabindex="-1">
                <div class="d-flex align-items-center">
                    <div class="tab-icon"><i class="material-icons-outlined me-1">all_inclusive</i>
                    </div>
                    <div class="tab-title">{{ __('All Releases') }}</div>
                </div>
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link" data-bs-toggle="pill" href="#tabs-draft" role="tab" aria-selected="false" tabindex="-1">
                <div class="d-flex align-items-center">
                    <div class="tab-icon"><i class="material-icons-outlined me-1">description</i>
                    </div>
                    <div class="tab-title">{{ __('Draft') }}</div>
                </div>
            </a>
        </li>
    </ul>
    <div class="tab-content" id="tab-content">
        <div class="tab-pane fade show active" id="tabs-album" role="tabpanel">
            <table class="table albums" id="albums">
                <thead>
                    <tr>
                        <th>{{ __('Album') }}</th>
                        <th>{{ __('Number of Tracks') }}</th>
                        <th>{{ __('Release Status') }}</th>
                        <th>{{ __('Release Date') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
            </table>
        </div>
        <div class="tab-pane fade" id="tabs-single" role="tabpanel">
            <table class="table albums" id="singles">
                <thead>
                    <tr>
                        <th>{{ __('Single') }}</th>
                        <th>{{ __('Release Status') }}</th>
                        <th>{{ __('Release Date') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
            </table>
        </div>
        <div class="tab-pane fade" id="tabs-rejected" role="tabpanel">
            <div class="alert alert-danger">
                <div class="d-flex align-items-center">
                    <div class="ms-3">
                        {{ __('All rejected releases will be deleted after 5 days from rejection date. Please make sure to submit your revision before deletion date.') }}
                    </div>
                </div>
            </div>
            <table class="table albums" id="rejected">
                <thead>
                    <tr>
                        <th>{{ __('Album/Single') }}</th>
                        <th>{{ __('Type') }}</th>
                        <th>{{ __('Reason') }}</th>
                        <th>{{ __('Will Be Deleted By') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
            </table>
        </div>
        <div class="tab-pane fade" id="tabs-all" role="tabpanel">
            <table class="table albums" id="all">
                <thead>
                    <tr>
                        <th>{{ __('Album') }}</th>
                        <th>{{ __('Number of Tracks') }}</th>
                        <th>{{ __('Release Status') }}</th>
                        <th>{{ __('Release Date') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
            </table>
        </div>
        <div class="tab-pane fade" id="tabs-draft" role="tabpanel">
            <div class="alert alert-danger">
                <div class="d-flex align-items-center">
                    <div class="ms-3">
                        {{ __('All draft releases will be deleted after 5 days from last update. Please make sure to submit your draft release before deletion date.') }}
                    </div>
                </div>
            </div>
            <table class="table albums" id="albums-draft">
                <thead>
                    <tr>
                        <th>{{ __('Album') }}</th>
                        <th>{{ __('Number of Tracks') }}</th>
                        <th>{{ __('Will Be Deleted By') }}</th>
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
    <div class="modal fade" id="release-delete-modal" aria-modal="true" role="dialog">
        <form id="release-delete-form" method="POST">
            @method('DELETE')
            @csrf
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">{{ __('Delete Release') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p>{{ __('Are you sure you want to delete this release?') }}</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-danger">{{ __('Delete') }}</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection
@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <style>
        .release-type {
            cursor: pointer;
        }

        img.cover {
            object-fit: cover
        }

        .release-type {
            transition: background-color 0.3s, color 0.3s;
        }

        .release-type:hover {
            background-color: #f5f5f5;
            color: black;
        }

        .albums td {
            vertical-align: middle;
            width: fit-content;
        }

        .albums td .actions {
            display: flex;
            flex-wrap: nowrap;
            justify-content: end;
        }

        .albums td .actions a {
            flex: 1 1 45%;
            box-sizing: border-box;
            padding: 10px;
            margin: 0px 5px;
        }

        @media (max-width: 768px) {
            #albums td .actions a {
                flex: 1 1 100%;
            }
        }
    </style>
@endpush
@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    <script>
        const L = {
            untitledAlbum: @json(__('Untitled Album')),
            view: @json(__('View')),
            edit: @json(__('Edit')),
            delete: @json(__('Delete')),
            album: @json(__('Album')),
            single: @json(__('Single')),
        };

        function deleteRelease(id) {
            $('#release-delete-form').attr('action', "{{ route('releases.destroy', ':id') }}".replace(':id', id));
            $('#release-delete-modal').modal('show');
        }

        function badge_release(status) {
            if (status == 'pending') {
                return `@include('components.badge-release', ['status' => 'pending'])`;
            } else if (status == 'revision') {
                return `@include('components.badge-release', ['status' => 'revision'])`;
            } else if (status == 'review') {
                return `@include('components.badge-release', ['status' => 'review'])`;
            } else if (status == 'uploading') {
                return `@include('components.badge-release', ['status' => 'uploading'])`;
            } else if (status == 'released') {
                return `@include('components.badge-release', ['status' => 'released'])`;
            } else if (status == 'rejected') {
                return `@include('components.badge-release', ['status' => 'rejected'])`;
            } else if (status == 'draft') {
                return `@include('components.badge-release', ['status' => 'draft'])`;
            } else {
                return `<span class="badge bg-secondary">${status}</span>`;
            }
        }

        $(document).ready(function () {
            $('.release-type').click(function () {
                window.location.href = $(this).data('link');
            });

            $('#albums').DataTable({
                responsive: true,
                autoWidth: false,
                columnDefs: [
                    { responsivePriority: 1, targets: 0 },
                    { responsivePriority: 2, targets: -1 },
                    { responsivePriority: 3, targets: -2 },
                    { responsivePriority: 3, targets: -3 },
                ],
                data: @json($albums),
                columns: [
                    {
                        render: function (data, type, row) {
                            var cover = "/build/images/album-placeholder.webp";

                            if (row.thumbnail_url) {
                                cover = row.thumbnail_url;
                            }

                            var artist = '-';
                            if (row.primaryartists?.[0]) {
                                artist = row.primaryartists?.[0]?.name ?? (row.primaryartists?.[0]?.name ?? row.primaryartists?.[0]);
                            }
                            var title = row.title ?? L.untitledAlbum
                            return `
                                    <div class="d-flex flex-row align-items-center">
                                        <img class="cover" src="${cover}" width="50" height="50">
                                        <div class="ms-3">
                                            <p class="fw-bold mb-1">${title}</p>
                                            <p class="text-muted mb-0">${artist}</p>
                                        </div>
                                    </div>
                                `;
                        }
                    },
                    { data: "tracknum" },
                    {
                        render: function (data, type, row) {
                            return badge_release(row.status);
                        }
                    },
                    {
                        render: function (data, type, row) {
                            return row.releaseon ? new Date(row.releaseon).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';
                        }
                    },
                    {
                        render: function (data, type, row) {
                            var link = "{{ route('v2.release.show', ':id') }}".replace(':id', row.id);
                            return `<div class="actions"><a href="${link}" class="btn btn-sm btn-outline-primary">${L.view}</a>`;
                        }
                    }
                ],
            });

            $('#singles').DataTable({
                responsive: true,
                autoWidth: false,
                columnDefs: [
                    { responsivePriority: 1, targets: 0 },
                    { responsivePriority: 2, targets: -1 },
                    { responsivePriority: 3, targets: -2 },
                    { responsivePriority: 3, targets: -3 },
                ],
                data: @json($singles),
                columns: [
                    {
                        render: function (data, type, row) {
                            var cover = "/build/images/album-placeholder.webp";
                            if (row.thumbnail_url) {
                                cover = row.thumbnail_url;
                            }

                            var artist = '-';
                            if (row.primaryartists?.[0]) {
                                artist = row.primaryartists?.[0]?.name ?? (row.primaryartists?.[0]?.name ?? row.primaryartists?.[0]);
                            }
                            var title = row.title ?? L.untitledAlbum
                            return `
                                    <div class="d-flex flex-row align-items-center">
                                        <img class="cover" src="${cover}" width="50" height="50">
                                        <div class="ms-3">
                                            <p class="fw-bold mb-1">${title}</p>
                                            <p class="text-muted mb-0">${artist}</p>
                                        </div>
                                    </div>
                                `;
                        }
                    },
                    {
                        render: function (data, type, row) {
                            return badge_release(row.status);
                        }
                    },
                    {
                        render: function (data, type, row) {
                            return row.releaseon ? new Date(row.releaseon).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';
                        }
                    },
                    {
                        render: function (data, type, row) {
                            var link = "{{ route('v2.release.show', ':id') }}".replace(':id', row.id);
                            return `<div class="actions"><a href="${link}" class="btn btn-sm btn-outline-primary">${L.view}</a>`;
                        }
                    }
                ],
            });

            $('#rejected').DataTable({
                responsive: true,
                autoWidth: false,
                columnDefs: [
                    { responsivePriority: 1, targets: 0 },
                    { responsivePriority: 2, targets: -1 },
                    { responsivePriority: 3, targets: -2 },
                ],
                data: @json($rejected),
                columns: [
                    {
                        render: function (data, type, row) {
                            var cover = "/build/images/album-placeholder.webp";
                            if (row.thumbnail_url) {
                                cover = row.thumbnail_url;
                            }

                            var artist = '-';
                            if (row.primaryartists?.[0]) {
                                artist = row.primaryartists?.[0]?.name ?? (row.primaryartists?.[0]?.name ?? row.primaryartists?.[0]);
                            }
                            var title = row.title ?? L.untitledAlbum
                            return `
                                    <div class="d-flex flex-row align-items-center">
                                        <img class="cover" src="${cover}" width="50" height="50">
                                        <div class="ms-3">
                                            <p class="fw-bold mb-1">${title}</p>
                                            <p class="text-muted mb-0">${artist}</p>
                                        </div>
                                    </div>
                                `;
                        }
                    },
                    {
                        render: function (data, type, row) {
                            return row.type == 'album' ? L.album : L.single;
                        }
                    },
                    { data: "reason" },
                    {
                        render: function (data, type, row) {
                            return row.delete_by ? new Date(row.delete_by).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';
                        }
                    },
                    {
                        render: function (data, type, row) {
                            var link = "{{ route('v2.release.edit', ':id') }}".replace(':id', row.id);
                            return `<div class="actions"><a href="${link}" class="btn btn-sm btn-outline-primary">${L.edit}</a>
                                    <a href="javascript:void(0)" class="btn btn-sm btn-outline-danger" onclick="deleteRelease(${row.id})">${L.delete}</a></div>`;
                        }
                    }
                ],
            });

            $('#all').DataTable({
                responsive: true,
                autoWidth: false,
                columnDefs: [
                    { responsivePriority: 1, targets: 0 },
                    { responsivePriority: 2, targets: -1 },
                    { responsivePriority: 3, targets: -2 },
                    { responsivePriority: 3, targets: -3 },
                ],
                data: @json($releases),
                columns: [
                    {
                        render: function (data, type, row) {
                            var cover = "/build/images/album-placeholder.webp";
                            if (row.thumbnail_url) {
                                cover = row.thumbnail_url;
                            }

                            var artist = '-';
                            if (row.primaryartists?.[0]) {
                                artist = row.primaryartists?.[0]?.name ?? (row.primaryartists?.[0]?.name ?? row.primaryartists?.[0]);
                            }

                            var title = row.title ?? L.untitledAlbum
                            return `
                                    <div class="d-flex flex-row align-items-center">
                                        <img class="cover" src="${cover}" width="50" height="50">
                                        <div class="ms-3">
                                            <p class="fw-bold mb-1">${title}</p>
                                            <p class="text-muted mb-0">${artist}</p>
                                        </div>
                                    </div>
                                `;
                        }
                    },
                    { data: "tracknum" },
                    {
                        render: function (data, type, row) {
                            return badge_release(row.status);
                        }
                    },
                    {
                        render: function (data, type, row) {
                            return row.releaseon ? new Date(row.releaseon).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';
                        }
                    },
                    {
                        render: function (data, type, row) {
                            var link = "{{ route('v2.release.show', ':id') }}".replace(':id', row.id);
                            return `<div class="actions"><a href="${link}" class="btn btn-sm btn-outline-primary">${L.view}</a>`;
                        }
                    }
                ],
            });

            $('#albums-draft').DataTable({
                responsive: true,
                autoWidth: false,
                columnDefs: [
                    { responsivePriority: 1, targets: 0 },
                    { responsivePriority: 2, targets: -1 },
                    { responsivePriority: 3, targets: -2 },
                ],
                data: @json($draft),
                columns: [
                    {
                        render: function (data, type, row) {
                            var cover = "/build/images/album-placeholder.webp";
                            if (row.thumbnail_url) {
                                cover = row.thumbnail_url;
                            }

                            var artist = '-';
                            if (row.primaryartists?.[0]) {
                                artist = row.primaryartists?.[0]?.name ?? (row.primaryartists?.[0]?.name ?? row.primaryartists?.[0]);
                            }

                            var title = row.title ?? L.untitledAlbum
                            return `
                                    <div class="d-flex flex-row align-items-center">
                                        <img class="cover" src="${cover}" width="50" height="50">
                                        <div class="ms-3">
                                            <p class="fw-bold mb-1">${title}</p>
                                            <p class="text-muted mb-0">${artist}</p>
                                        </div>
                                    </div>
                                `;
                        }
                    },
                    { data: "tracknum" },
                    {
                        render: function (data, type, row) {
                            return row.delete_by ? new Date(row.delete_by).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';
                        }
                    },
                    {
                        render: function (data, type, row) {
                            var link = "{{ route('v2.release.edit', ':id') }}".replace(':id', row.id);
                            return `<div class="actions"><a href="${link}" class="btn btn-sm btn-outline-primary">${L.edit}</a>
                                    <a href="#" class="btn btn-sm btn-outline-danger" onclick="deleteRelease(${row.id})">${L.delete}</a></div>`;
                        }
                    }
                ],
            });
        });
    </script>
@endpush