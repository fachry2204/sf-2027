@extends('layouts.app')
@section('title')
    Aggregator Reporting
@endsection
@section('content')
@php
    $icon = fn ($d) => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
    $done = $reportingSummary['total_batches'] ? round($reportingSummary['completed'] / $reportingSummary['total_batches'] * 100) : 0;
    $figures = [
        ['#3b82f6', __('Total Report Batches'), $reportingSummary['total_batches'], __('All uploaded report files'), '<path d="m12 3 8 4v10l-8 4-8-4V7zM4 7l8 4 8-4M12 11v10"/>'],
        ['#7c3aed', __('Rows Processed'), $reportingSummary['total_rows'], __('Total rows across all batches'), '<path d="M3 5h18v14H3zM3 10h18M3 15h18M9 10v9"/>'],
        ['#16a34a', __('Completed'), $reportingSummary['completed'], __('Ready to use in reporting'), '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>'],
        ['#d97706', __('Needs Attention'), $reportingSummary['needs_attention'], __('Awaiting a processing step'), '<path d="M12 4 2 20h20zM12 10v4M12 17v.5"/>'],
    ];
@endphp
<div class="kt rp">
    <section class="kt-wrap kt-hero">
        <span class="kt-mark">{!! $icon('<path d="M4 20h16M7 20v-7M12 20V5M17 20v-10"/>') !!}</span>
        <div><h4>{{ __('Aggregator Reporting') }}</h4><p>{{ __('Upload, review, and manage your aggregator reporting batches.') }}</p></div>
        <div class="rp-actions">
            <button type="button" class="kt-btn" data-bs-toggle="modal" data-bs-target="#earnings-modal">{!! $icon('<path d="M12 4v11M7 10l5 5 5-5M4 20h16"/>') !!}{{ __('Export & Revenue') }}</button>
            @can('upload-reporting')
                <button type="button" class="kt-btn" data-bs-toggle="modal" data-bs-target="#recheck-modal">{!! $icon('<path d="M20 11a8 8 0 0 0-14-4L4 9M4 4v5h5M4 13a8 8 0 0 0 14 4l2-2M20 20v-5h-5"/>') !!}{{ __('Recheck New ISRCs') }}</button>
                <button type="button" class="kt-btn is-primary" data-bs-toggle="modal" data-bs-target="#upload-modal">{!! $icon('<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>') !!}{{ __('Upload Report') }}</button>
            @endcan
        </div>
    </section>

    <section class="rp-figures">
        @foreach ($figures as [$color, $label, $value, $hint, $path])
            <div class="kt-wrap rp-figure" style="--rp:{{ $color }}">
                <div class="rp-label"><span class="kt-mark">{!! $icon($path) !!}</span>{{ $label }}</div>
                <strong>{{ number_format($value) }}</strong>
                @if ($loop->index === 2)
                    <span class="kt-meter"><i style="width:{{ $done }}%"></i></span>
                @endif
                <small>{{ $hint }}</small>
            </div>
        @endforeach
    </section>

    <div class="kt-tabs rp-tabs" role="tablist">
        <button type="button" role="tab" class="active" data-bs-toggle="tab" data-bs-target="#batches">{{ __('Report Batches') }}</button>
        <button type="button" role="tab" data-bs-toggle="tab" data-bs-target="#attention">{{ __('Needs Attention') }} <i>{{ $reportingSummary['needs_attention'] }}</i></button>
        <button type="button" role="tab" data-bs-toggle="tab" data-bs-target="#periods">{{ __('Per Month') }}</button>
        <button type="button" role="tab" data-bs-toggle="tab" data-bs-target="#orphans">{{ __('Releases Without Account') }} <i>{{ $orphans->count() }}</i></button>
    </div>

    <div class="tab-content">
        @foreach (['batches' => 'batches-table', 'attention' => 'attention-table'] as $pane => $tableId)
            <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="{{ $pane }}" role="tabpanel">
                <section class="kt-wrap">
                    <table id="{{ $tableId }}" class="table w-100 rp-batches">
                        <thead><tr>
                            <th>{{ __('File Name') }}</th>
                            <th>{{ __('Sheet') }}</th>
                            <th>{{ __('# of Rows') }}</th>
                            <th>{{ __('Uploaded By') }}</th>
                            <th>{{ __('Uploaded At') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th class="text-end">{{ __('Action') }}</th>
                        </tr></thead>
                    </table>
                </section>
            </div>
        @endforeach
        <div class="tab-pane fade" id="periods" role="tabpanel">
            <section class="kt-wrap">
                <div class="table-responsive">
                    <table class="table w-100">
                        <thead><tr>
                            <th>{{ __('Reporting Month') }}</th>
                            @foreach (\App\Support\Aggregators::all() as $name)
                                <th>{{ $name }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($periods as $month => $rows)
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($month)->translatedFormat('F Y') }}</td>
                                    @foreach (array_keys(\App\Support\Aggregators::all()) as $name)
                                        @php $cell = $rows->firstWhere('source', $name); @endphp
                                        <td>
                                            @if ($cell)
                                                {{ number_format($cell->total_rows, 0, ',', '.') }} {{ __('rows') }}
                                                @if ($cell->files > 1)<span class="badge bg-warning text-dark">{{ $cell->files }} file</span>@endif
                                            @else
                                                <span class="text-muted">{{ __('Not uploaded') }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="tab-pane fade" id="orphans" role="tabpanel">
            <section class="kt-wrap">
                <div class="rp-note">
                    <span>{{ __('Tracks in reports whose ISRC does not match any account yet.') }}</span>
                    @can('upload-reporting')
                        <button type="button" class="kt-btn is-primary" data-bs-toggle="modal" data-bs-target="#recheck-modal">{{ __('Recheck New ISRCs') }}</button>
                    @endcan
                </div>
                <table id="orphans-table" class="table w-100">
                    <thead><tr>
                        <th>{{ __('Track Title') }}</th>
                        <th>{{ __('Artist') }}</th>
                        <th>ISRC</th>
                        <th>UPC</th>
                        <th>{{ __('# of Rows') }}</th>
                    </tr></thead>
                </table>
            </section>
        </div>
    </div>
</div>
@endsection
@push('modals')
    <div class="modal fade" id="earnings-modal" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header border-bottom-0 py-2">
                    <h5 class="modal-title">{{ __('Export & Revenue') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body">
                            <p>{{ __('Use the filter below to view detailed earnings report. The data is filtered based on the reporting month.') }}</p>
                            <form id="filter-report">
                                {{-- <div class="row mb-3">
                                    <div class="col-lg-4 mb-3 mb-lg-0">
                                        <label for="userid" class="form-label">User</label>
                                        <select name="userid" id="userid" class="form-select form-select-sm">
                                            @foreach ($userprofiles as $userprofile)
                                            <option value="{{ $userprofile->id }}">{{ $userprofile->full_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-lg-4 mb-3 mb-lg-0">
                                        <label for="upc" class="form-label">UPC</label>
                                        <input type="text" name="upc" id="upc" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-lg-4 mb-3 mb-lg-0">
                                        <label for="isrc" class="form-label">ISRC</label>
                                        <input type="text" name="isrc" id="isrc" class="form-control form-control-sm">
                                    </div>
                                </div> --}}
                                <div class="row mb-3 justify-content-center">
                                    <div class="col-lg-3 mb-3 mb-lg-0">
                                        <label for="profileid" class="form-label">{{ __('User') }}</label>
                                        <select name="profileid" id="profileid" class="form-select form-select-sm">
                                            <option value="">{{ __('Any') }}</option>
                                            @foreach ($userprofiles as $userprofile)
                                                <option value="{{ $userprofile->id }}">{{ $userprofile->full_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-lg-3 mb-3 mb-lg-0">
                                        <label for="artist" class="form-label">{{ __('Artist') }}</label>
                                        <select name="artist" id="artist" class="form-select form-select-sm">
                                            <option value="">{{ __('Any') }}</option>
                                            @foreach ($artists as $artist)
                                                <option value="{{ $artist }}">{{ $artist }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="row mb-3 justify-content-center">
                                    <div class="col-lg-2 col-sm-6 mb-3 mb-lg-0">
                                        <label for="period" class="form-label">{{ __('Period') }}</label>
                                        <select name="period" id="period" class="form-select form-select-sm">
                                            @foreach ($years as $year)
                                                <option value="{{ $year }}">{{ $year }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-lg-2 col-sm-6 mb-3 mb-lg-0">
                                        <label for="quarter" class="form-label">{{ __('Quarter') }}</label>
                                        <select name="quarter" id="quarter" class="form-select form-select-sm">
                                            <option value="1">Q1</option>
                                            <option value="2">Q2</option>
                                            <option value="3">Q3</option>
                                            <option value="4">Q4</option>
                                        </select>
                                    </div>
                                    <div class="col-lg-2 col-sm-6 mb-3 mb-lg-0">
                                        <label for="platform" class="form-label">{{ __('Platform') }}</label>
                                        <select name="platform" id="platform" class="form-select form-select-sm">
                                            <option value="">{{ __('Any') }}</option>
                                            @foreach ($platforms as $platform)
                                                <option value="{{ $platform }}">{{ $platform }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-lg-3 col-sm-6 mb-3 mb-lg-0">
                                        <label for="region" class="form-label">{{ __('Country/Region') }}</label>
                                        <select name="region" id="region" class="form-select form-select-sm">
                                            <option value="">{{ __('Any') }}</option>
                                            @foreach ($regions as $region)
                                                <option value="{{ $region }}">{{ $region }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="d-flex gap-2 justify-content-center">
                                    <button type="submit" class="btn btn-primary btn-sm">{{ __('Get Data') }}</button>
                                    <button type="submit" form="export-report" class="btn btn-outline-secondary btn-sm">
                                        <i class="material-icons-outlined material-symbols-outlined me-1"
                                            style="font-size: 16px; vertical-align: middle;">download</i>
                                        {{ __('Export Report') }}
                                    </button>
                                </div>
                            </form>
                            <form id="export-report" action="{{ route('admin.releases.reporting.export') }}" method="POST"
                                class="d-none">
                                @csrf
                                <input type="hidden" name="profileid" id="export-profileid">
                                <input type="hidden" name="artist" id="export-artist">
                                <input type="hidden" name="period" id="export-period">
                                <input type="hidden" name="quarter" id="export-quarter">
                                <input type="hidden" name="platform" id="export-platform">
                                <input type="hidden" name="region" id="export-region">
                            </form>
                    <div class="row g-3 my-1">
                        <div class="col-md-4"><div class="rp-money"><small>{{ __('Total Revenue') }}</small><h5 id="sum-total">{{ __('Waiting for data...') }}</h5></div></div>
                        <div class="col-md-4"><div class="rp-money"><small>{{ __('Aggregator Share') }}</small><h5 id="sum-aggregator">{{ __('Waiting for data...') }}</h5></div></div>
                        <div class="col-md-4"><div class="rp-money"><small>{{ __('Client Share') }}</small><h5 id="sum-client">{{ __('Waiting for data...') }}</h5></div></div>
                    </div>
                    <div class="table-responsive position-relative">
                        <table id="rows-table" class="table table-stripped table-sm" style="width: 100%">
                            <thead>
                                <th>{{ __('Quarter') }}</th>
                                <th>{{ __('Month') }}</th>
                                <th>{{ __('Title') }}</th>
                                <th>{{ __('Artist') }}</th>
                                <th>UPC</th>
                                <th>ISRC</th>
                                <th>{{ __('Platform') }}</th>
                                <th>{{ __('Qty') }}</th>
                                <th>{{ __('Country') }}</th>
                                <th>{{ __('Total Revenue (Rupiah)') }}</th>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="upload-modal" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="upload-report" method="POST" action="{{ route('admin.releases.reporting.upload') }}"
                enctype="multipart/form-data" class="m-0">
                @csrf
                <div class="modal-content">
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Upload Report') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="source" class="form-label">{{ __('Report Source') }}</label>
                            <select name="source" id="source" class="form-select" required>
                                @foreach (\App\Support\Aggregators::all() as $slug => $name)
                                    <option value="{{ $slug }}" @selected(old('source') === $slug)>{{ $name }}</option>
                                @endforeach
                            </select>

                        </div>
                        <div id="alert-believe" class="source-alert alert alert-warning fade show">
                            <div class="d-flex align-items-center">
                                <div class="ms-3">
                                    <h6 class="mb-0 text-warning">{{ __('Attention!') }}</h6>
                                    <div>{{ __('Report must be in Excel format and has the following columns:') }}
                                        <ul>
                                            <li>{{ __('Reporting Month') }}</li>
                                            <li>{{ __('Sales Month') }}</li>
                                            <li>{{ __('Platform') }}</li>
                                            <li>{{ __('Country / Region') }}</li>
                                            <li>{{ __('Label Name') }}</li>
                                            <li>{{ __('Artist Name') }}</li>
                                            <li>{{ __('Release Title') }}</li>
                                            <li>{{ __('Track Title') }}</li>
                                            <li>UPC</li>
                                            <li>ISRC</li>
                                            <li>{{ __('Quantity') }}</li>
                                            <li>{{ __('Net Revenue') }}</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="alert-soundon" class="source-alert alert alert-warning fade d-none">
                            <div class="d-flex align-items-center">
                                <div class="ms-3">
                                    <h6 class="mb-0 text-warning">{{ __('Attention!') }}</h6>
                                    <div>{{ __('Report must be in Excel format and has the following columns:') }}
                                        <ul>
                                            <li>{{ __('Sales Period') }}</li>
                                            <li>{{ __('Reporting Period') }}</li>
                                            <li>{{ __('Track Title') }}</li>
                                            <li>ISRC</li>
                                            <li>{{ __('Track Artists') }}</li>
                                            <li>{{ __('UPC Code') }}</li>
                                            <li>{{ __('Album Title') }}</li>
                                            <li>{{ __('Store Name') }}</li>
                                            <li>{{ __('Sales Region') }}</li>
                                            <li>{{ __('Units of Sold') }}</li>
                                            <li>{{ __('Final Royalty') }}</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @foreach (array_filter(\App\Support\Aggregators::list(), fn ($a) => isset($a['columns'])) as $slug => $aggregator)
                            <div id="alert-{{ $slug }}" class="source-alert alert alert-warning fade d-none">
                                {{ __('Report must be in Excel format and has the following columns:') }} {{ implode(', ', $aggregator['columns']) }}
                            </div>
                        @endforeach
                        <div id="alert-lokamusik" class="source-alert alert alert-warning fade d-none">
                            <div class="d-flex align-items-center">
                                <div class="ms-3">
                                    <h6 class="mb-0 text-warning">{{ __('Attention!') }}</h6>
                                    <div>{{ __('Report must be in Excel format and has the following columns:') }}
                                        <ul>
                                            <li>period</li>
                                            <li>sales_period</li>
                                            <li>isrc</li>
                                            <li>upc</li>
                                            <li>title</li>
                                            <li>artist</li>
                                            <li>label_name</li>
                                            <li>platform</li>
                                            <li>country</li>
                                            <li>sales_type</li>
                                            <li>sales_unit</li>
                                            <li>client_net_share</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="report" class="form-label">{{ __('Upload Excel File') }}</label>
                            <input type="file" class="form-control" id="report" name="report"
                                accept="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel"
                                required>
                        </div>
                        <div class="mb-3">
                            <label for="sheet" class="form-label">{{ __('Sheet Name (optional)') }}</label>
                            <input type="text" class="form-control" id="sheet" name="sheet" placeholder="{{ __('Sheet1') }}">
                        </div>
                        <div class="mb-3">
                            <label for="report-currency" class="form-label">{{ __('Currency') }}</label>
                            <select name="currency" id="report-currency" class="form-select" required>
                                <option value="">{{ __('Choose currency') }}</option>
                                @foreach (['IDR' => 'Rupiah (IDR)', 'USD' => 'Dollar (USD)', 'EUR' => 'Euro (EUR)'] as $code => $name)
                                    <option value="{{ $code }}" @selected(old('currency') === $code)>{{ $name }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">{{ __('Rupiah reports need no exchange rate.') }}</div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label for="report-month" class="form-label">{{ __('Reporting Month') }}</label>
                                <select name="month" id="report-month" class="form-select" required>
                                    <option value="">{{ __('Choose month') }}</option>
                                    @for ($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}" @selected(old('month') == $m)>{{ \Carbon\Carbon::create(2000, $m, 1)->translatedFormat('F') }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="col-5">
                                <label for="report-year" class="form-label">{{ __('Reporting Year') }}</label>
                                <input type="number" name="year" id="report-year" class="form-control" min="2000" max="2100" value="{{ old('year', now()->year) }}" required>
                            </div>
                        </div>
                        <div class="mb-0">
                            <label for="report-existing" class="form-label">{{ __('If this month already has a report') }}</label>
                            <select name="existing" id="report-existing" class="form-select">
                                <option value="">{{ __('Stop and tell me') }}</option>
                                <option value="append">{{ __('Follow-up report: add only new rows') }}</option>
                                <option value="replace">{{ __('Replace old report (only if not yet in a transaction)') }}</option>
                            </select>
                            <div class="form-text">{{ __('If the aggregator corrected figures, choose Replace; a follow-up would count them twice.') }}</div>
                        </div>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="submit" class="btn btn-primary">{{ __('Upload') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="delete-modal" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="delete-form" method="POST">
                    @csrf
                    @method('DELETE')
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Delete Report') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <p>{{ __('Are you sure you want to delete this report?') }}</p>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-danger">{{ __('Delete') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="recheck-modal" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="recheck-form" method="POST" action="{{ route('admin.releases.reporting.recheck') }}">
                    @csrf
                    <div class="modal-header border-bottom-0 py-2">
                        <h5 class="modal-title">{{ __('Recheck Report') }}</h5>
                        <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                            <i class="material-icons-outlined">close</i>
                        </a>
                    </div>
                    <div class="modal-body">
                        <p>{{ __('Are you sure you want to recheck existing report?') }}</p>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-primary">{{ __('Proceed Recheck') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endpush
@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <link href="{{ asset('css/sf-contracts.css') }}?v={{ filemtime(public_path('css/sf-contracts.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/sf-reporting.css') }}?v={{ filemtime(public_path('css/sf-reporting.css')) }}" rel="stylesheet">
@endpush
@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    <script type="application/json" id="json-batches">@json($batches)</script>
    @php
        $rpText = ['view' => __('View'), 'delete' => __('Delete'), 'noAttention' => __('No reports need attention')];
    @endphp
    <script>
        function badge_reporting(status) {
            if (status == 'pending_import') {
                return `@include('components.badge-reporting', ['status' => 'pending_import'])`;
            } else if (status == 'pending_review') {
                return `@include('components.badge-reporting', ['status' => 'pending_review'])`;
            } else if (status == 'pending_rate') {
                return `@include('components.badge-reporting', ['status' => 'pending_rate'])`;
            } else if (status == 'pending_calculation') {
                return `@include('components.badge-reporting', ['status' => 'pending_calculation'])`;
            } else if (status == 'failed') {
                return `@include('components.badge-reporting', ['status' => 'failed'])`;
            } else if (status == 'completed') {
                return `@include('components.badge-reporting', ['status' => 'completed'])`;
            } else {
                return `<span class="badge bg-secondary">${status}</span>`;
            }
        }
        function deleteReport(id) {
            $('#delete-form').attr('action', "{{ route('admin.releases.reporting.destroy', ':id') }}".replace(':id', id));
            $('#delete-modal').modal('show');
        }
        $(document).ready(function () {
            setTimeout(() => $('#source').trigger('change'));
            $('#source').change(function (e) {
                $('.source-alert').removeClass('fade show');
                $('.source-alert').addClass('d-none');
                $('#alert-' + e.target.value).removeClass('d-none');
                $('#alert-' + e.target.value).addClass('fade show');
            });

            // File names, uploaders and titles come from users and spreadsheets; DataTables inserts HTML.
            const esc = (value) => $('<i>').text(value ?? '').html();
            const lang = document.documentElement.lang || 'id';
            const batches = JSON.parse(document.getElementById('json-batches').textContent);
            const showUrl = "{{ route('admin.releases.reporting.show', ':id') }}";
            const canDelete = @json(auth()->user()->can('delete-reporting'));
            const text = @json($rpText);
            const dom = '<"kt-tools"lf><"kt-scroll"t><"kt-foot"ip>';
            const number = { display: (data) => '<b>' + Number(data || 0).toLocaleString('en-US') + '</b>', _: (data) => data };

            const batchColumns = [
                { data: 'original_filename', render: { display: (name) => {
                    const short = String(name).replace(/^\d{8}-\d{6}_/, '').replace(/\.xlsx?$/i, '');
                    return '<div class="rp-file"><b>' + esc(short) + '</b><small>' + esc(name) + '</small></div>';
                }, _: (name) => name } },
                { data: 'sheet', render: (sheet) => esc(sheet) || '—' },
                { data: 'total_rows', render: number },
                { data: 'uploader', render: { display: (name) => {
                    const initials = String(name || '?').trim().split(/\s+/).slice(0, 2).map((w) => w.charAt(0)).join('').toUpperCase();
                    return '<div class="rp-who"><span class="kt-ava">' + esc(initials) + '</span>' + esc(name) + '</div>';
                }, _: (name) => name } },
                { data: 'created_at', render: { display: (date) => date ? new Date(date).toLocaleDateString(lang, { day: 'numeric', month: 'short', year: 'numeric' }) : '—', _: (date) => date } },
                { data: 'status', render: { display: (status) => badge_reporting(status), _: (status) => status } },
                { data: 'id', orderable: false, searchable: false, render: (id) => {
                    let html = '<a class="kt-btn" href="' + showUrl.replace(':id', id) + '">' + esc(text.view) + '</a>';
                    if (canDelete) {
                        html += '<button type="button" class="kt-btn rp-delete" onclick="deleteReport(' + Number(id) + ')" title="' + esc(text.delete) + '" aria-label="' + esc(text.delete) + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg></button>';
                    }
                    return '<div class="kt-acts">' + html + '</div>';
                } }
            ];

            $('#batches-table').DataTable({ data: batches, order: [[4, 'desc']], columns: batchColumns, dom, autoWidth: false });
            $('#attention-table').DataTable({
                data: batches.filter((row) => row.status !== 'completed'),
                order: [[4, 'desc']], columns: batchColumns, dom, autoWidth: false,
                language: { emptyTable: text.noAttention },
            });
            $('#orphans-table').DataTable({
                data: @json($orphans),
                order: [[4, 'desc']], dom, autoWidth: false,
                columns: [
                    { data: 'track_title', render: (v) => '<b>' + esc(v) + '</b>' },
                    { data: 'artist_name', render: (v) => esc(v) },
                    { data: 'isrc', render: (v) => esc(v) },
                    { data: 'upc', render: (v) => esc(v) },
                    { data: 'total_rows', render: number },
                ],
            });

            $('#earnings-modal').one('shown.bs.modal', function () {
                $('#rows-table').DataTable({
                    "ajax": {
                        "url": "{{ route('admin.releases.reporting.get_data') }}",
                        "dataType": "json",
                        "type": "GET",
                        "dataSrc": function (json) {
                            $('#sum-total').text(json.sum_total);
                            $('#sum-aggregator').text(json.sum_aggregator);
                            $('#sum-client').text(json.sum_client);
                            return json.results;
                        },
                        "data": function (d) {
                            d.profileid = $('#profileid').val();
                            d.artist = $('#artist').val();
                            d.upc = $('#upc').val();
                            d.isrc = $('#isrc').val();
                            d.platform = $('#platform').val();
                            d.region = $('#region').val();
                            d.period = $('#period').val();
                            d.quarter = $('#quarter').val();
                        },
                    },
                    "columns": [
                        { "data": "quarter" },
                        { "data": "month" },
                        { "data": "track_title" },
                        { "data": "artist_name" },
                        { "data": "upc" },
                        { "data": "isrc" },
                        { "data": "platform" },
                        { "data": "views" },
                        { "data": "region" },
                        {
                            "data": "rupiah",
                            // "render": function(data, type, row) {
                            //     return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR' }).format(data);
                            // },
                        }
                    ],
                });
            });

            $('#filter-report').on('submit', function (e) {
                e.preventDefault();
                $('#rows-table').DataTable().ajax.reload();
            });

            // Handle export form submission
            $('#export-report').submit(function (e) {
                // Copy filter values to export form
                $('#export-profileid').val($('#filter-report select[name=profileid]').val());
                $('#export-artist').val($('#filter-report select[name=artist]').val());
                $('#export-period').val($('#filter-report select[name=period]').val());
                $('#export-quarter').val($('#filter-report select[name=quarter]').val());
                $('#export-platform').val($('#filter-report select[name=platform]').val());
                $('#export-region').val($('#filter-report select[name=region]').val());
            });
        });
    </script>
@endpush
