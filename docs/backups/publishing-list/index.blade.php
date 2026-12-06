{{-- v2 listing. Lists every record and links CRUD to the v2 pages; the v1
     listing does the same for the v1 pages. Delete here goes through the v2
     admin route. The DataTables source and the exports stay on their shared
     routes. --}}
@extends('layouts.app')
@section('title')
{{ __('All Publishing') }}
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between mb-5">
        <h4 class="mb-0 fs-2">{{ __('All Publishing') }}</h4>
        {{-- Enabled here, unlike the v1 listing it was copied from: v2 has a
             working admin create flow. Gated on create-publishing, which is the
             permission the route requires (the v1 copy named create-releases). --}}
        @can('create-publishing')
            <a href="{{ route('v2.admin.publishing.create') }}" class="btn btn-primary btn-sm">{{ __('Create Publishing for User') }}</a>
        @endcan
    </div>
@endsection
@section('content')
    @php
        $sections = [
            'pending' => [
                'name' => 'Pending',
                'icon' => 'hourglass_empty'
            ],
            'review' => [
                'name' => 'Under Review',
                'icon' => 'overview'
            ],
            // Admin-only stages inside status `review`.
            'process_upload' => [
                'name' => __('Process Upload'),
                'icon' => 'pending_actions'
            ],
            'uploading' => [
                'name' => 'Uploading',
                'icon' => 'cloud_upload'
            ],
            'completed' => [
                'name' => 'Completed',
                'icon' => 'check_circle'
            ],
            'rejected' => [
                'name' => 'Rejected',
                'icon' => 'cancel_presentation'
            ],
            'all' => [
                'name' => 'All Publishing',
                'icon' => 'all_inclusive'
            ],
            'draft' => [
                'name' => 'Draft',
                'icon' => 'description'
            ]
        ];
    @endphp
    <ul class="nav nav-pills mb-4">
        @foreach ($sections as $key => $section)
            <li class="nav-item">
                @if ($loop->first)
                    <a class="nav-link active" data-bs-toggle="pill" href="#tabs-{{ $key }}" role="tab" aria-selected="true">
                @else
                    <a class="nav-link" data-bs-toggle="pill" href="#tabs-{{ $key }}" role="tab" aria-selected="false" tabindex="-1">
                @endif
                    <div class="d-flex align-items-center">
                        <div class="tab-icon"><i class="material-icons-outlined material-symbols-outlined me-1">{{ $section['icon'] }}</i>
                        </div>
                        <div class="tab-title">{{ $section['name'] }}</div>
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
                            <th>{{ __('Track Title') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Due Date') }}</th>
                            <th>{{ __('Finished At') }}</th>
                            <th>{{ __('Uploaded By') }}</th>
                            <th>{{ __('Uploaded At') }}</th>
                            <th>{{ __('Contract Expired At') }}</th>
                            <th>{{ __('Action') }}</th>
                        </tr>
                    </thead>
                </table>
            </div>
        @endforeach
    </div>
@endsection

@push('modals')
    <!-- confirm deletion modal -->
    <div class="modal fade" id="confirm-delete-publishing-modal" tabindex="-1" aria-labelledby="deletePublishingLabel"
        aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deletePublishingLabel">{{ __('Confirmation') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body">
                    {{ __('Are you sure you want to delete this publishing request? This action cannot be undone, and all songwriter entries on this request will be removed.') }}
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <form method="POST" id="delete-publishing-form">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">{{ __('Delete Publishing') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endpush

@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <style>
        .publishing-type {
            cursor: pointer;
        }
        img.cover {
            object-fit: cover;
        }
        .publishing-type {
            transition: background-color 0.3s, color 0.3s;
        }
        .publishing-type:hover {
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
            untitledTrack: @json(__('Untitled Track')),
            view: @json(__('View')),
            delete: @json(__('Delete')),
        };

        const STAGE_BADGES = {
            process_upload: `<span class="badge bg-info text-dark">{{ __('Process Upload') }}</span>`,
            uploading: `<span class="badge bg-info text-dark">{{ __('Uploading') }}</span>`,
        };

        function badge_publishing(status, stage) {
            if (status == 'pending') {
                return `@include('components.badge-publishing', [ 'status' => 'pending' ])`;
            } else if (status == 'review') {
                return `@include('components.badge-publishing', [ 'status' => 'review' ])` + (STAGE_BADGES[stage] ? ' ' + STAGE_BADGES[stage] : '');
            } else if (status == 'completed') {
                return `@include('components.badge-publishing', [ 'status' => 'completed' ])`;
            } else if (status == 'rejected') {
                return `@include('components.badge-publishing', [ 'status' => 'rejected' ])`;
            } else if (status == 'cancelled') {
                return `@include('components.badge-publishing', [ 'status' => 'cancelled' ])`;
            } else if (status == 'draft') {
                return `@include('components.badge-publishing', [ 'status' => 'draft' ])`;
            }else {
                return `<span class="badge bg-secondary">${status}</span>`;
            }
        }

        function deletePublishing(event) {
            var url = $(event.target).data('url');
            $('#delete-publishing-form').attr('action', url);
            $('#confirm-delete-publishing-modal').modal('show');
        }

        @can('delete-publishing')
        const canDeletePublishing = true;
        @else
        const canDeletePublishing = false;
        @endcan

        $(document).ready(function() {

            // Initialize DataTable
            ['pending', 'review', 'process_upload', 'uploading', 'completed', 'rejected', 'draft', 'all'].forEach(element => {
                let url = "{{ route('admin.publishing.get_data', ':status') }}".replace(':status', element);
                $('#' + element).DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: url,
                    responsive: true,
                    pageLength: 10,
                    lengthChange: false,
                    columnDefs: [
                        { responsivePriority: 1, targets: 0 },
                        { responsivePriority: 2, targets: -1, orderable: false, searchable: false },
                        { responsivePriority: 3, targets: -3 },
                    ],
                    order: [[5, 'desc']],
                    columns: [
                        {
                            render: function(data, type, row) {
                            var artist = row.performer ?? '-';
                            var title = row.title ?? L.untitledTrack
                            return `
                                <div class="d-flex flex-row align-items-center">
                                    <div class="ms-3">
                                        <p class="fw-bold mb-1">${title}</p>
                                        <p class="text-muted mb-0">${artist}</p>
                                    </div>
                                </div>
                            `;
                            }
                        },
                        {
                            render: function(data, type, row) {
                            return badge_publishing(row.status, row.review_stage);
                            }
                        },
                        {
                            data: "due_date",
                            render: {
                                display: function(data, type, row) {
                                    return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                },
                                sort: function(data, type, row) {
                                    return data;
                                }
                            }
                        },
                        {
                            data: "finished_at",
                            render: {
                                display: function(data, type, row) {
                                    return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                },
                                sort: function(data, type, row) {
                                    return data;
                                }
                            }
                        },
                        {
                            data: "fullname",
                            defaultContent: "-",
                            render: function(data, type, row) {
                                return data;
                            }
                        },
                        {
                            data: "created_at",
                            render: {
                                display: function(data, type, row) {
                                    return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                },
                                sort: function(data, type, row) {
                                    return data;
                                }
                            }
                        },
                        {
                            data: "contract_expired_at",
                            render: {
                                display: function(data, type, row) {
                                    return data ? new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';

                                },
                                sort: function(data, type, row) {
                                    return data;
                                }
                            }
                        },
                        {
                            data: "id",
                            render: function(data, type, row) {
                                var link = "{{ route('v2.admin.publishing.show', ':id') }}".replace(':id', data);
                                var deleteUrl = "{{ route('v2.admin.publishing.destroy', ':id') }}".replace(':id', data);
                                var actions = `<div class="actions"><a href="${link}" class="btn btn-sm btn-outline-primary">${L.view}</a>`;
                                if (canDeletePublishing) {
                                    actions += `<a href="javascript:void(0)" class="btn btn-sm btn-outline-danger" data-url="${deleteUrl}" onclick="deletePublishing(event)">${L.delete}</a>`;
                                }
                                actions += `</div>`;
                                return actions;
                            }
                        }
                    ],
                });
            });
        });
    </script>
@endpush
