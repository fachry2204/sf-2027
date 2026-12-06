@extends('layouts.app')
@section('title')
Aggregator Contracts
@endsection
@section('content')
@php
    $total = $generatedContractUsers + $usersWithoutContract;
    $coverage = $total ? round($generatedContractUsers / $total * 100) : 0;
    $icon = fn ($d) => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
@endphp
<div class="kt">
    <section class="kt-wrap kt-hero">
        <span class="kt-mark">{!! $icon('<path d="M14 3H6v18h12V7zM14 3v4h4M9 12h6M9 16h6"/>') !!}</span>
        <div><h4>{{ __('Aggregator Contracts') }}</h4><p>{{ __('Manage user contracts for your aggregator partnership.') }}</p></div>
        @can('generate-contracts')
            <button type="button" class="kt-btn is-primary" data-bs-toggle="modal" data-bs-target="#create-contract-modal">{!! $icon('<path d="M12 5v14M5 12h14"/>') !!}{{ __('Create Contract') }}</button>
        @endcan
    </section>

    <section class="kt-figures">
        <div class="kt-wrap kt-figure is-green">
            <span class="kt-mark">{!! $icon('<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>') !!}</span>
            <small>{{ __('Contracts Generated') }}</small><strong>{{ number_format($generatedContractUsers) }}</strong>
        </div>
        <div class="kt-wrap kt-figure">
            <span class="kt-mark">{!! $icon('<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-4 3-6 6-6s6 2 6 6M17 8v6M14 11h6"/>') !!}</span>
            <small>{{ __('Users Without Contract') }}</small><strong>{{ number_format($usersWithoutContract) }}</strong>
            <button type="button" class="kt-link" id="review-users">{{ __('Review Users') }} →</button>
        </div>
        <div class="kt-wrap kt-figure">
            <span class="kt-mark">{!! $icon('<path d="M4 20h16M7 20v-7M12 20V5M17 20v-10"/>') !!}</span>
            <small>{{ __('Contract coverage') }}</small><strong>{{ $coverage }}%</strong>
            <span class="kt-meter"><i style="width:{{ $coverage }}%"></i></span>
        </div>
    </section>

    <section class="kt-wrap">
        <div class="kt-tools">
            <div class="kt-tabs" role="tablist">
                <button type="button" role="tab" class="on" aria-selected="true" data-tab="all">{{ __('All Contracts') }}</button>
                <button type="button" role="tab" aria-selected="false" data-tab="none">{{ __('No Contract Yet') }}</button>
                <button type="button" role="tab" aria-selected="false" data-tab="nopdf">{{ __('Without Stamp Duty') }}</button>
            </div>
            <input type="search" id="kt-search" placeholder="{{ __('Search name or document number') }}" aria-label="{{ __('Search name or document number') }}">
            <select id="kt-length" aria-label="{{ __('Rows per page') }}"><option>10</option><option>25</option><option>50</option></select>
        </div>
        <div class="kt-scroll">
            <table class="table w-100 mb-0" id="kt-table">
                <thead><tr><th>{{ __('User') }}</th><th>{{ __('Document Number') }}</th><th>{{ __('Date Created') }}</th><th class="text-end">{{ __('Actions') }}</th></tr></thead>
            </table>
        </div>
    </section>
</div>
@endsection
@push('modals')
    @can('generate-contracts')
        <div class="modal fade" id="create-contract-modal">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Create Aggregator Contract') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <p>{{ __('Please input the contract details') }}</p>
                        <form id="create-contract-form" action="{{ route('admin.releases.contract.store') }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <input type="hidden" name="type" value="aggregator">
                            <div class="row">
                                <div class="col-md-12 mb-3">
                                    <label for="profileid">{{ __('User') }} <span class="text-danger">*</span></label>
                                    <select name="profileid" id="profileid" class="form-select form-select-sm" required>
                                        @foreach ($profiles as $profile)
                                            <option value="{{ $profile->id }}" @disabled(!$profile->feature_aggregator)>{{ $profile->full_name }}</option>
                                        @endforeach
                                    </select>

                                    <input type="hidden" name="type" value="aggregator">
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
@push('modals')
    @can('upload-contracts')
        <div class="modal fade" id="upload-contract-modal">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Upload Stamped Contract') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="fw-bold" id="upload-contract-name"></p>
                        <input type="file" name="file" class="form-control" accept="application/pdf" required>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button class="btn btn-primary" type="submit">{{ __('Upload') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan
@endpush
@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <link href="{{ asset('css/sf-contracts.css') }}?v={{ filemtime(public_path('css/sf-contracts.css')) }}" rel="stylesheet">
@endpush
@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    @php
        $config = [
            'urls' => [
                'all' => route('admin.releases.contract.get_data'),
                'none' => route('admin.releases.contract.get_data_per_user', ['without_contract' => 1]),
                'nopdf' => route('admin.releases.contract.get_data', ['no_pdf' => 1]),
            ],
            'view' => route('admin.releases.contract.view_raw', ':id'),
            'pdf' => route('admin.releases.contract.view_uploaded', ':id'),
            'upload' => route('admin.releases.contract.pdf_upload', ':id'),
            'canCreate' => auth()->user()->can('generate-contracts'),
            'canUpload' => auth()->user()->can('upload-contracts'),
            'text' => [
                'view' => __('Non-Stamped Contract'),
                'pdf' => __('Stamped Contract'),
                'create' => __('Create Contract'),
                'upload' => __('Upload Stamped'),
                'none' => __('None yet'),
            ],
        ];
    @endphp
    <script>
        $(function () {
            var cfg = @json($config);
            var tab = 'all';
            // Names are typed by users and DataTables inserts cells as HTML.
            var esc = function (value) { return $('<i>').text(value == null ? '' : value).html(); };
            var table = $('#kt-table').DataTable({
                processing: true,
                serverSide: true,
                autoWidth: false,
                dom: 'rt<"kt-foot"ip>',
                ajax: cfg.urls.all,
                pageLength: 10,
                order: [[2, 'desc']],
                columns: [
                    { data: 'fullname', render: function (name) {
                        var initials = String(name || '?').trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0); }).join('').toUpperCase();
                        return '<div class="kt-who"><span class="kt-ava">' + esc(initials) + '</span>' + esc(name) + '</div>';
                    } },
                    { data: 'docnum', defaultContent: '', render: function (number, type, row) {
                        return row.id ? '<span class="kt-doc">' + esc(number || '-') + '</span>' : '<span class="kt-muted">' + esc(cfg.text.none) + '</span>';
                    } },
                    { data: 'created_at', defaultContent: '', render: function (date) {
                        return date ? new Date(date).toLocaleDateString(document.documentElement.lang || 'id', { day: 'numeric', month: 'long', year: 'numeric' }) : '—';
                    } },
                    { data: 'id', defaultContent: '', orderable: false, searchable: false, render: function (id, type, row) {
                        var html = '';
                        if (!id) {
                            if (cfg.canCreate) html = '<button type="button" class="kt-btn is-primary js-create" data-profile="' + esc(row.profile_id) + '">+ ' + esc(cfg.text.create) + '</button>';
                        } else {
                            html = '<a class="kt-btn" target="_blank" href="' + cfg.view.replace(':id', id) + '">' + esc(cfg.text.view) + '</a>';
                            if (row.file) html += '<a class="kt-btn" target="_blank" href="' + cfg.pdf.replace(':id', id) + '">' + esc(cfg.text.pdf) + '</a>';
                            if (tab === 'nopdf' && cfg.canUpload) html += '<button type="button" class="kt-btn is-primary js-upload" data-id="' + id + '">' + esc(cfg.text.upload) + '</button>';
                        }
                        return '<div class="kt-acts">' + html + '</div>';
                    } }
                ]
            });

            function show(name) {
                tab = name;
                $('.kt-tabs button').each(function () {
                    var on = this.dataset.tab === name;
                    $(this).toggleClass('on', on).attr('aria-selected', on);
                });
                table.order(name === 'none' ? [0, 'asc'] : [2, 'desc']);
                table.ajax.url(cfg.urls[name]).load();
            }
            $('.kt-tabs button').on('click', function () { show(this.dataset.tab); });
            $('#review-users').on('click', function () { show('none'); });

            var wait;
            $('#kt-search').on('input', function () {
                var value = this.value;
                clearTimeout(wait);
                wait = setTimeout(function () { table.search(value).draw(); }, 300);
            });
            $('#kt-length').on('change', function () { table.page.len(+this.value).draw(); });

            $('#kt-table').on('click', '.js-create', function () {
                $('#profileid').val(this.dataset.profile).trigger('change');
                bootstrap.Modal.getOrCreateInstance('#create-contract-modal').show();
            });
            $('#kt-table').on('click', '.js-upload', function () {
                var row = table.row($(this).closest('tr')).data();
                $('#upload-contract-modal form').attr('action', cfg.upload.replace(':id', this.dataset.id));
                $('#upload-contract-name').text(row.fullname + ' · ' + (row.docnum || '-'));
                bootstrap.Modal.getOrCreateInstance('#upload-contract-modal').show();
            });
        });
    </script>
@endpush
