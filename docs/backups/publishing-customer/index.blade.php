{{-- v2 listing. Lists every record and links CRUD to the v2 pages; the v1
     listing does the same for the v1 pages. Delete here goes through the v2
     customer route; the v1 listing keeps the v1 Alpine delete. The DataTables
     source and the exports stay on their shared routes. --}}
@extends('layouts.app')
@section('title')
    {{ __('Publishing') }}
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between mb-5">
        <h4 class="mb-0 fs-2">{{ __('Publishing') }}</h4>
        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('v2.publishing.create') }}" class="btn btn-primary btn-sm">{{ __('Create Publishing Request') }}</a>
        </div>
    </div>
@endsection
@section('content')
    @include('components.publishing-migration-banner')

    <div class="table-responsive">
        <table class="table table-striped" id="requests-table" style="width:100%">
            <thead>
                <tr>
                    <th>{{ __('Title') }}</th>
                    <th>{{ __('Artist') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Created At') }}</th>
                    <th>{{ __('Due Date') }}</th>
                    <th style="width: 20%">{{ __('Action') }}</th>
                </tr>
            </thead>
            <tbody>
            </tbody>
        </table>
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
@endpush
@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    <script type="application/json" id="json-publishings">@json($publishings)</script>
    <script>
        const L = {
            view: @json(__('View')),
            edit: @json(__('Edit')),
            delete: @json(__('Delete')),
        };

        function deletePublishing(event) {
            var url = $(event.target).data('url');
            $('#delete-publishing-form').attr('action', url);
            $('#confirm-delete-publishing-modal').modal('show');
        }

        function badge_publishing(status) {
            if (status == 'pending') {
                return `@include('components.badge-publishing', ['status' => 'pending'])`;
            } else if (status == 'review') {
                return `@include('components.badge-publishing', ['status' => 'review'])`;
            } else if (status == 'completed') {
                return `@include('components.badge-publishing', ['status' => 'completed'])`;
            } else if (status == 'rejected') {
                return `@include('components.badge-publishing', ['status' => 'rejected'])`;
            } else if (status == 'cancelled') {
                return `@include('components.badge-publishing', ['status' => 'cancelled'])`;
            } else if (status == 'draft') {
                return `@include('components.badge-publishing', ['status' => 'draft'])`;
            } else {
                return `<span class="badge bg-secondary">${status}</span>`;
            }
        }

        $(document).ready(function () {
            $('#requests-table').DataTable({
                data: JSON.parse(document.getElementById('json-publishings').textContent),
                columns: [
                    { data: 'title' },
                    { data: 'performer' },
                    {
                        data: 'status',
                        render: function (data, type, row) {
                            return badge_publishing(data);
                        }
                    },
                    {
                        data: 'created_at',
                        render: function (data, type, row) {
                            if (data) {
                                return new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' });
                            }

                            else {
                                return '-';
                            }
                        }
                    },
                    {
                        data: 'due_date',
                        render: function (data, type, row) {
                            if (data) {
                                return new Date(data).toLocaleString(document.documentElement.lang === 'id' ? 'id-ID' : 'default', { month: 'long', day: 'numeric', year: 'numeric' });
                            }

                            else {
                                return '-';
                            }
                        }
                    },
                    {
                        data: 'id',
                        render: function (data, type, row) {
                            let url = '#';
                            let btn = L.view;
                            if (row.status == 'draft') {
                                url = '{{ route('v2.publishing.edit', ':id') }}'.replace(':id', row.id);
                                btn = L.edit;
                            }
                            else {
                                url = '{{ route('v2.publishing.show', ':id') }}'.replace(':id', row.id);
                            }
                            let deleteUrl = '{{ route('v2.publishing.destroy', ':id') }}'.replace(':id', row.id);
                            let actions = `<a href="${url}" class="btn btn-outline-primary btn-sm">${btn}</a>`;
                            if (row.status == 'draft' || row.status == 'rejected') {
                                actions += `<a href="javascript:void(0)" class="btn btn-outline-danger btn-sm ms-2" `
                                         + `data-url="${deleteUrl}" onclick="deletePublishing(event)">${L.delete}</a>`;
                            }
                            return actions;
                        }
                    },
                ]
            });
        });
    </script>
@endpush