{{-- v2 listing. Lists every record and links CRUD to the v2 pages; the v1
     listing does the same for the v1 pages. Delete, the DataTables source and
     the exports stay on their shared routes: they are generation-agnostic. --}}
@extends('layouts.app')
@section('title')
    {{ __('All Releases') }}
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between mb-5">
        <h4 class="mb-0 fs-2">{{ __('All Releases') }}</h4>
        <div class="d-flex gap-2">
            <form action="{{ route('admin.releases.export.releases') }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm">
                    <i class="material-icons-outlined material-symbols-outlined me-1"
                        style="font-size: 16px; vertical-align: middle;">download</i>
                    {{ __('Export Releases') }}
                </button>
            </form>
            <form action="{{ route('admin.releases.export.tracks') }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm">
                    <i class="material-icons-outlined material-symbols-outlined me-1"
                        style="font-size: 16px; vertical-align: middle;">download</i>
                    {{ __('Export Tracks') }}
                </button>
            </form>
            @can('create-releases')
                <a href="{{ route('v2.admin.release.create') }}" class="btn btn-primary btn-sm">{{ __('Create Release for User') }}</a>
            @endcan
        </div>
    </div>
@endsection
@section('content')
    @php
        $sections = [
            'pending' => [
                'name' => 'Pending',
                'icon' => 'hourglass_empty',
                'count' => isset($by_status['pending']) ? $by_status['pending'] : 0
            ],
            'revision' => [
                'name' => 'Revision',
                'icon' => 'redo',
                'count' => isset($by_status['revision']) ? $by_status['revision'] : 0
            ],
            'review' => [
                'name' => 'Under Review',
                'icon' => 'overview',
                'count' => isset($by_status['review']) ? $by_status['review'] : 0
            ],
            'uploading' => [
                'name' => 'Uploading',
                'icon' => 'arrow_upload_progress',
                'count' => isset($by_status['uploading']) ? $by_status['uploading'] : 0
            ],
            'rejected' => [
                'name' => 'Rejected',
                'icon' => 'cancel_presentation',
                'count' => isset($by_status['rejected']) ? $by_status['rejected'] : 0
            ],
            'released' => [
                'name' => 'Published',
                'icon' => 'published_with_changes',
                'count' => isset($by_status['released']) ? $by_status['released'] : 0
            ],
            'all' => [
                'name' => 'All Releases',
                'icon' => 'all_inclusive',
                'count' => isset($by_status['all']) ? $by_status['all'] : 0
            ],
            'draft' => [
                'name' => 'Draft',
                'icon' => 'description',
                'count' => isset($by_status['draft']) ? $by_status['draft'] : 0
            ]
        ];

        // Limited viewers (e.g. Partner) only see published releases.
        if (!auth()->user()->can('view-releases-all')) {
            $sections = ['released' => $sections['released']];
        }
    @endphp

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card rounded-4">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between gap-3">
                        <div
                            class="wh-48 d-flex bg-danger text-danger bg-opacity-10 align-items-center justify-content-center rounded-circle">
                            <span class="material-icons-outlined">album</span>
                        </div>
                        <div class="">
                            <h4 class="mb-0">{{ $by_type['album'] ?? 0 }}</h4>
                            <p class="mb-0">{{ __('Albums Released') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card rounded-4">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between gap-3">
                        <div
                            class="wh-48 d-flex bg-info text-info bg-opacity-10 align-items-center justify-content-center rounded-circle">
                            <span class="material-icons-outlined">library_music</span>
                        </div>
                        <div class="">
                            <h4 class="mb-0">{{ $by_type['single'] ?? 0 }}</h4>
                            <p class="mb-0">{{ __('Singles Released') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card rounded-4">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between gap-3">
                        <div
                            class="wh-48 d-flex bg-success text-success bg-opacity-10 align-items-center justify-content-center rounded-circle">
                            <span class="material-icons-outlined">music_note</span>
                        </div>
                        <div class="">
                            <h4 class="mb-0">{{ $by_type['tracks'] ?? 0 }}</h4>
                            <p class="mb-0">{{ __('Total Tracks') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <ul class="nav nav-pills mb-4">
        @foreach ($sections as $key => $section)
            <li class="nav-item">
                @if ($loop->first)
                    <a class="nav-link active" data-bs-toggle="pill" href="#tabs-{{ $key }}" role="tab" aria-selected="true">
                @else
                        <a class="nav-link" data-bs-toggle="pill" href="#tabs-{{ $key }}" role="tab" aria-selected="false"
                            tabindex="-1">
                    @endif
                        <div class="d-flex align-items-center">
                            <div class="tab-icon"><i
                                    class="material-icons-outlined material-symbols-outlined me-1">{{ $section['icon'] }}</i>
                            </div>
                            <div class="tab-title">{{ $section['name'] }} (<span class="count">{{ $section['count'] }}</span>)
                            </div>
                        </div>
                    </a>
            </li>
        @endforeach
    </ul>
    <div class="tab-content" id="tab-content">
        @foreach ($sections as $key => $section)
            @if ($loop->first)
                <div class="tab-pane fade show active" id="tabs-{{ $key }}" role="tabpanel">
            @else
                    <div class="tab-pane fade" id="tabs-{{ $key }}" role="tabpanel">
                @endif
                    <table class="table albums table-striped" id="{{ $key }}" style="width: 100%">
                        <thead>
                            <tr>
                                <th>{{ __('Album') }}</th>
                                <th>{{ __('Number of Tracks') }}</th>
                                <th>{{ __('Release Status') }}</th>
                                <th>{{ __('Release Date') }}</th>
                                <th>{{ __('Uploaded By') }}</th>
                                <th>{{ __('Aggregator') }}</th>
                                <th>{{ __('Uploaded At') }}</th>
                                @if (in_array($key, ['released', 'all']))
                                    <th>{{ __('Verified At') }}</th>
                                    <th>{{ __('Contract Expiry Date') }}</th>
                                @endif
                                <th>{{ __('Action') }}</th>
                            </tr>
                        </thead>
                    </table>
                </div>
        @endforeach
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
                flex-wrap: wrap;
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
            };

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
                // A top-bar search should land on the tab that holds every release, not on Pending.
                if (new URLSearchParams(location.search).get('q')) { $('.nav-pills a[href="#tabs-all"]').tab('show'); }
                $('.release-type').click(function () {
                    window.location.href = $(this).data('link');
                });

                // Initialize DataTable (only for the tabs rendered for this user)
                @json(array_keys($sections)).forEach(element => {
                    let url = "{{ route('admin.releases.get_data', ':status') }}".replace(':status', element);
                    let columns = [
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
                                            <img class="cover" src="${cover}" width="50" height="50" loading="lazy" onerror="this.onerror=null;this.src='/build/images/album-placeholder.webp';">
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
                            data: "releaseon",
                            render: {
                                display: function (data, type, row) {
                                    return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                },
                                sort: function (data, type, row) {
                                    return data;
                                }
                            }
                        },
                        {
                            data: "fullname",
                            defaultContent: "-",
                            render: function (data, type, row) {
                                return data;
                            }
                        },
                        {
                            data: "aggregator",
                            defaultContent: "-",
                            render: function (data, type, row) {
                                return data;
                            }
                        },
                        {
                            data: "created_at",
                            render: {
                                display: function (data, type, row) {
                                    return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                },
                                sort: function (data, type, row) {
                                    return data;
                                }
                            }
                        },
                        {
                            data: "id",
                            render: function (data, type, row) {
                                var link = "{{ route('v2.admin.release.show', ':id') }}".replace(':id', data);
                                return `<div class="actions"><a href="${link}" class="btn btn-sm btn-outline-primary">${L.view}</a>`;
                            }
                        }
                    ];
                    if (['released', 'all'].includes(element)) {
                        columns = [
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
                                                <img class="cover" src="${cover}" width="50" height="50" loading="lazy" onerror="this.onerror=null;this.src='/build/images/album-placeholder.webp';">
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
                                data: "releaseon",
                                render: {
                                    display: function (data, type, row) {
                                        return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                    },
                                    sort: function (data, type, row) {
                                        return data;
                                    }
                                }
                            },
                            {
                                data: "fullname",
                                defaultContent: "-",
                                render: function (data, type, row) {
                                    return data;
                                }
                            },
                            {
                                data: "aggregator",
                                defaultContent: "-",
                                render: function (data, type, row) {
                                    return data;
                                }
                            },
                            {
                                data: "created_at",
                                render: {
                                    display: function (data, type, row) {
                                        return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                    },
                                    sort: function (data, type, row) {
                                        return data;
                                    }
                                }
                            },
                            {
                                data: "verified_at",
                                render: {
                                    display: function (data, type, row) {
                                        return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                    },
                                    sort: function (data, type, row) {
                                        return data;
                                    }
                                }
                            },
                            {
                                data: "contract_expired_at",
                                render: {
                                    display: function (data, type, row) {
                                        return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                    },
                                    sort: function (data, type, row) {
                                        return data;
                                    }
                                }
                            },
                            {
                                data: "id",
                                render: function (data, type, row) {
                                    var link = "{{ route('v2.admin.release.show', ':id') }}".replace(':id', data);
                                    return `<div class="actions"><a href="${link}" class="btn btn-sm btn-outline-primary">${L.view}</a>`;
                                }
                            }
                        ];

                    }

                    $('#' + element).DataTable({
                        processing: true,
                        serverSide: true, search: { search: new URLSearchParams(location.search).get('q') || '' },
                        ajax: url,
                        responsive: true,
                        pageLength: 10,
                        lengthChange: true,
                        columnDefs: [
                            { responsivePriority: 1, targets: 0 },
                            {
                                responsivePriority: 2, targets: -1,
                                orderable: false,
                                searchable: false
                            },
                            {
                                responsivePriority: 3,
                                targets: ['released', 'all'].includes(element) ? -4 : -2,
                            },
                        ],
                        order: [
                            6,
                            'desc'
                        ],
                        columns,
                    });
                });
            });
        </script>
    @endpush