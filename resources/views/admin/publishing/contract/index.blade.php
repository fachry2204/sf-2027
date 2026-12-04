@extends('layouts.app')
@section('title')
Publishing Contracts
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between mb-5">
        <h4 class="mb-0 fs-2">{{ __('Publishing Contracts') }}</h4>
        @can('generate-contracts')
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#create-contract-modal">{{ __('Create Contract') }}</button>
        @endcan
    </div>
@endsection
@section('content')

    <ul class="nav nav-pills mb-3 fw-bold">
        <li class="nav-item">
            <button class="nav-link active" id="contracts-tab" data-bs-toggle="tab" data-bs-target="#contracts" type="button" role="tab" aria-controls="contracts" aria-selected="true">{{ __('All Contracts') }}</button>
        </li>
        <li class="nav-item" id="per-user">
            <button class="nav-link" id="per-users-tab" data-bs-toggle="tab" data-bs-target="#per-users" type="button" role="tab" aria-controls="per-users" aria-selected="false">{{ __('Per User') }}</button>
        </li>
    </ul>

    <div class="tab-content pb-5">
        <div class="tab-pane fade show active" id="contracts" role="tabpanel" aria-labelledby="contracts-tab">
            <table class="table table-striped" id="all-table">
                <thead>
                    <th>{{ __('User') }}</th>
                    <th>{{ __('Document Number') }}</th>
                    <th>{{ __('Date Created') }}</th>
                    <th>{{ __('Actions') }}</th>
                </thead>
            </table>
        </div>
        <div class="tab-pane fade" id="per-users" role="tabpanel" aria-labelledby="per-users-tab">
            <p>{{ __('This table only lists users with the publishing feature enabled, and the agreement raised against their profile.') }}</p>
            <table class="table table-striped table-sm" style="width:100%" id="user-table">
                <thead>
                    <th>{{ __('User') }}</th>
                    <th>{{ __('Document Number') }}</th>
                    <th>{{ __('Date Created') }}</th>
                    <th>{{ __('Actions') }}</th>
                </thead>
            </table>
        </div>
    </div>

@endsection
@push('modals')
    @can('generate-contracts')
        <div class="modal fade" id="create-contract-modal">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Create Publishing Contract') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <p>{{ __('Please input the contract details') }}</p>
                        <form id="create-contract-form" action="{{ route('admin.publishing.contract.store') }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <input type="hidden" name="type" value="publishing">
                            <div class="row">
                                <div class="col-md-12 mb-3">
                                    <label for="profileid">{{ __('User') }} <span class="text-danger">*</span></label>
                                    <select name="profileid" id="profileid" class="form-select form-select-sm" required>
                                        @foreach ($profiles as $profile)
                                            <option value="{{ $profile->id }}" @disabled(!$profile->feature_publishing)>{{ $profile->full_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-5 mb-3">
                                    <label for="number">{{ __('Document Number') }} <span class="text-danger">*</span></label>
                                    <input type="number" name="number" class="form-control" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="month">{{ __('Month') }} <span class="text-danger">*</span></label>
                                    <select type="text" name="month" class="form-control" required>
                                        <option value="1">{{ __('January (I)') }}</option>
                                        <option value="2">{{ __('February (II)') }}</option>
                                        <option value="3">{{ __('March (III)') }}</option>
                                        <option value="4">{{ __('April (IV)') }}</option>
                                        <option value="5">{{ __('May (V)') }}</option>
                                        <option value="6">{{ __('June (VI)') }}</option>
                                        <option value="7">{{ __('July (VII)') }}</option>
                                        <option value="8">{{ __('August (VIII)') }}</option>
                                        <option value="9">{{ __('September (IX)') }}</option>
                                        <option value="10">{{ __('October (X)') }}</option>
                                        <option value="11">{{ __('November (XI)') }}</option>
                                        <option value="12">{{ __('December (XII)') }}</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="year">{{ __('Year') }} <span class="text-danger">*</span></label>
                                    <input type="text" name="year" class="form-control" required>
                                </div>
                                @can('upload-contracts')
                                    <div class="col-12 mb-3">
                                        <label for="pdf">{{ __('PDF file (optional)') }}</label>
                                        <input type="file" name="pdf" class="form-control" accept="application/pdf">
                                    </div>
                                @endcan
                            </div>

                        </form>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button class="btn btn-primary" type="submit" form="create-contract-form">{{ __('Create Contract') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endcan
@endpush
@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <style>
        #user-table td{
            height: 40px;
        }
        #user-table td:first-child {
            /* white-space: nowrap; */
            width: 30%;
        }
        #user-table td:last-child{
            width: 15%;
        }
    </style>
@endpush
@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    <script>
        $(document).ready(function() {
            $('#all-table').DataTable({
                processing: true,
                serverSide: true,
                ajax: "{{ route('admin.publishing.contract.get_data') }}",
                pageLength: 10,
                lengthChange: false,
                columnDefs: [
                    { targets: 3, orderable: false, searchable: false },
                ],
                order: [[ 2, "desc" ]],
                columns: [
                    { data: 'fullname' },
                    {
                        data: 'docnum',
                        render: {
                            display: function(data, type, row) {
                                return data ? data : '-';
                            },
                            sort: function(data, type, row) {
                                return row.sort;
                            }
                        }
                    },
                    {
                        data: "created_at",
                        render: {
                            display: function(data, type, row) {
                                return data ? new Date(data).toLocaleDateString('default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';
                            },
                            sort: function(data, type, row) {
                                return data;
                            }
                        }
                    },
                    {
                        data: 'id',
                        render: function(data, type, row) {
                            if(data) {
                                var generate_url = "{{ route('admin.publishing.contract.view', ':id') }}".replace(':id', data);
                                var generate = `<a href="${generate_url}" target="_blank" class="btn btn-outline-primary btn-sm">View Contract</a>`;
                                var pdf_url = "{{ route('admin.publishing.contract.view_uploaded', ':id') }}".replace(':id', data);
                                var pdf = row.file ? `<a href="${pdf_url}" target="_blank" class="btn btn-outline-primary btn-sm">PDF</a>` : '';
                                var v2_url = "{{ route('v2.admin.contract.pdf', ':id') }}".replace(':id', data);
                                var v2 = `<a href="${v2_url}" target="_blank" class="btn btn-outline-primary btn-sm">View v2</a>`;
                                return `<div class="d-flex justify-content-end" style="width: fit-content; gap: 5px">` + generate + pdf + v2 + `</div>`;
                            }
                        }
                    }
                ]
            });

            $('#user-table').DataTable({
                processing: true,
                serverSide: true,
                ajax: "{{ route('admin.publishing.contract.get_data_per_user') }}",
                pageLength: 10,
                lengthChange: true,
                columnDefs: [
                    { responsivePriority: 1, targets: 0 },
                    { responsivePriority: 2, targets: 1 },
                    { responsivePriority: 3, targets: 2 },
                    { responsivePriority: 4, targets: 3 },
                    { targets: 3, orderable: false, searchable: false },
                ],

                order: [[ 2, "desc" ]],
                columns: [
                    { data: 'fullname' },
                    {
                        defaultContent: "",
                        data: 'docnum',
                        render: {
                            display: function(data, type, row) {
                                return data ? data : '-';
                            },
                            sort: function(data, type, row) {
                                return row.sort;
                            }
                        }
                    },
                    {
                        defaultContent: "",
                        data: "created_at",
                        render: {
                            display: function(data, type, row) {
                                return data ? new Date(data).toLocaleDateString('default', { month: 'long', day: 'numeric', year: 'numeric' }) : '-';
                            },
                            sort: function(data, type, row) {
                                return data;
                            }
                        }
                    },
                    {
                        defaultContent: "",
                        data: 'id',
                        render: function(data, type, row) {
                            if(data) {
                                var generate_url = "{{ route('admin.publishing.contract.view', ':id') }}".replace(':id', data);
                                var generate = `<a href="${generate_url}" target="_blank" class="btn btn-outline-primary btn-sm">{{ __('View') }}</a>`;
                                var pdf_url = "{{ route('admin.publishing.contract.view_uploaded', ':id') }}".replace(':id', data);
                                var pdf = row.file ? `<a href="${pdf_url}" target="_blank" class="btn btn-outline-primary btn-sm">PDF</a>` : '';
                                var v2_url = "{{ route('v2.admin.contract.pdf', ':id') }}".replace(':id', data);
                                var v2 = `<a href="${v2_url}" target="_blank" class="btn btn-outline-primary btn-sm">View v2</a>`;
                                return `<div class="d-flex justify-content-end" style="width: fit-content; gap: 5px">` + generate + pdf + v2 + `</div>`;
                            }
                        }
                    }
                ]
            });
        });
    </script>
@endpush
