@extends('layouts.app')
@section('title')
Aggregator Transactions
@endsection
@section('content')
@php
    $icon = fn ($d) => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
    $filterIcons = [
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
        'year' => '<path d="M4 5h16v16H4zM4 10h16M8 3v4M16 3v4"/>',
        'quarter' => '<path d="m12 3 9 5-9 5-9-5zM3 13l9 5 9-5"/>',
        'status' => '<path d="M3 3h8l10 10-8 8L3 11zM7.5 7.5h.01"/>',
    ];
@endphp
<div class="kt st">
    <section class="st-intro">
        <div><h4>{{ __('Aggregator Transactions') }}</h4><p>{{ __('View and manage revenue transactions from aggregator partners.') }}</p></div>
        <svg class="st-wave" viewBox="0 0 260 60" aria-hidden="true"><path d="M0 40C40 10 70 55 110 30S180 5 260 28" /><path d="M96 24v14M106 14v32M116 6v46M126 18v26M136 10v38M146 22v18M156 27v8" /></svg>
        @can('generate-transactions')
            <button type="button" class="kt-btn is-primary" data-bs-toggle="modal" data-bs-target="#generate-transaction-modal">{!! $icon('<path d="M12 5v14M5 12h14"/>') !!}{{ __('Generate Transaction') }}</button>
        @endcan
    </section>

    <section class="kt-wrap st-filter">
        <h5>{!! $icon('<path d="M3 4h18l-7 8v7l-4 2v-9z"/>') !!}{{ __('Transaction Filter') }}</h5>
        <p>{{ __('Use the filter below to view transactions based on the selected criteria.') }}</p>
        <form id="filter-report" class="st-fields">
            <div class="st-field"><span aria-hidden="true">{!! $icon($filterIcons['user']) !!}{{ __('User') }}</span>
                <select name="userid" id="userid" class="form-select" aria-label="{{ __('User') }}">
                    <option value="">{{ __('Any') }}</option>
                    @foreach ($userprofiles as $userprofile)
                        <option value="{{ $userprofile->id }}">{{ $userprofile->full_name }}</option>
                    @endforeach
                </select>
            </div>
            <label for="year"><span>{!! $icon($filterIcons['year']) !!}{{ __('Year') }}</span>
                <select name="year" id="year" class="form-select">
                    @foreach ($years as $year)
                        <option value="{{ $year }}">{{ $year }}</option>
                    @endforeach
                </select>
            </label>
            <label for="quarter"><span>{!! $icon($filterIcons['quarter']) !!}{{ __('Quarter') }}</span>
                <select name="quarter" id="quarter" class="form-select">
                    <option value="">{{ __('Any') }}</option>
                    <option value="1">Q1</option>
                    <option value="2">Q2</option>
                    <option value="3">Q3</option>
                    <option value="4">Q4</option>
                </select>
            </label>
            <label for="status"><span>{!! $icon($filterIcons['status']) !!}{{ __('Status') }}</span>
                <select name="status" id="status" class="form-select">
                    <option value="">{{ __('Any') }}</option>
                    <option value="pending">{{ __('Pending') }}</option>
                    <option value="transferred">{{ __('Transferred') }}</option>
                    <option value="carried_over">{{ __('Carried Over') }}</option>
                </select>
            </label>
            <button type="submit" class="kt-btn is-primary">{!! $icon('<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>') !!}{{ __('Get Data') }}</button>
        </form>
    </section>

    <section class="st-figures">
        @foreach ([
            ['sum-total', __('Total Transaction'), '#16a34a', '<path d="M3 6h18v12H3zM3 10h18M7 15h4"/>'],
            ['sum-aggregator', __('Aggregator Share'), '#f59e0b', '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v12c0 1.700 3 3 7 3s7-1.300 7-3V6M5 12c0 1.700 3 3 7 3s7-1.300 7-3"/>'],
            ['sum-client', __('Client Share'), '#2563eb', '<circle cx="9" cy="8" r="3.500"/><path d="M3 20c0-4 3-6 6-6s6 2 6 6M16 5a3.500 3.500 0 0 1 0 7M18 14c2 .700 3 2.700 3 6"/>'],
        ] as [$id, $label, $color, $path])
            <div class="kt-wrap st-figure" style="--st:{{ $color }}">
                <span class="kt-mark">{!! $icon($path) !!}</span>
                <div><strong id="{{ $id }}">…</strong><small>{{ $label }}</small></div>
            </div>
        @endforeach
    </section>

    <div class="st-note">{!! $icon('<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.500v.01"/>') !!}<span>{{ __('The numbers above are taken from transactions with status') }} <strong>pending</strong> {{ __('or') }} <strong>transferred</strong>.</span></div>

    <div class="st-toolbar">
        <form id="export-report" action="{{ route('admin.releases.settlement.export') }}" method="POST" class="d-none">
            @csrf
            <input type="hidden" name="userid" id="export-userid">
            <input type="hidden" name="year" id="export-year">
            <input type="hidden" name="quarter" id="export-quarter">
            <input type="hidden" name="status" id="export-status">
        </form>
        <button type="submit" form="export-report" class="kt-btn st-export">{!! $icon('<path d="M12 4v11M7 10l5 5 5-5M4 20h16"/>') !!}{{ __('Export Report as CSV') }}</button>
        @can('delete-transactions')
            <button type="button" id="delete-selected-transactions" class="kt-btn st-delete" disabled>{!! $icon('<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>') !!}{{ __('Delete Selected') }} <span id="selected-transaction-count">(0)</span></button>
        @endcan
    </div>

    <section class="kt-wrap">
        <table id="rows-table" class="table w-100">
            <thead><tr>
                @can('delete-transactions')
                    <th class="transaction-select-column"><input type="checkbox" id="select-all-transactions" aria-label="{{ __('Select all eligible transactions') }}"></th>
                @endcan
                <th>{{ __('User') }}</th>
                <th>{{ __('Year') }}</th>
                <th>{{ __('Quarter') }}</th>
                <th>{{ __('Amount') }}</th>
                <th>{{ __('Status') }}</th>
                <th>{{ __('Generated At') }}</th>
                <th class="text-end">{{ __('Action') }}</th>
            </tr></thead>
        </table>
    </section>
</div>
@endsection
@push('modals')
    @can('delete-transactions')
        <div class="modal fade" id="delete-selected-transactions-modal" tabindex="-1" aria-labelledby="delete-selected-transactions-modal-label" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form id="delete-selected-transactions-form" method="POST" action="{{ route('admin.releases.settlement.destroy_bulk') }}">
                    @csrf
                    @method('DELETE')
                    <div id="selected-transaction-inputs"></div>
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="delete-selected-transactions-modal-label">{{ __('Delete Selected Transactions') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                        </div>
                        <div class="modal-body">{{ __('Delete') }} <strong id="selected-transaction-confirm-count">0</strong> {{ __('selected transaction(s)? Transactions that have been transferred cannot be deleted.') }}</div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-danger">{{ __('Delete Selected') }}</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <div class="modal fade" id="delete-transaction-modal" tabindex="-1" aria-labelledby="delete-transaction-modal-label" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form id="delete-transaction-form" method="POST">
                    @csrf
                    @method('DELETE')
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="delete-transaction-modal-label">{{ __('Delete Transaction') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                        </div>
                        <div class="modal-body">{{ __('This transaction has not been transferred. Are you sure you want to delete it?') }}</div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-danger">{{ __('Delete Transaction') }}</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endcan
    @can('generate-transactions')
        <div class="modal fade" id="generate-transaction-modal" tabindex="-1" aria-labelledby="generate-transaction-modal-label" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="generate-transaction-modal-label">{{ __('Generate Transaction') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-warning">
                            <div class="d-flex align-items-center">
                                <div class="ms-3">
                                    <h6 class="mb-0 text-warning">{{ __('Attention!') }}</h6>
                                    <ul>
                                        <li>{{ __('A list of transactions will be generated for your confirmation before being finalized.') }}</li>
                                        <li>{{ __('The transaction amount is automatically calculated from the submitted report corresponding to the chosen year and quarter.') }}</li>
                                        <li>{{ __('Revenue that has already been paid will not be included in the transaction amount.') }}</li>
                                        <li><span class="text-danger">{{ __('Starting from 2025 Q3,') }}</span> {{ __('carry over will be reset and will not include any carry over from 2025 Q2 and earlier due to new calculation algorithm.') }}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <form id="generate-transaction-form" method="POST" action="{{ route('admin.releases.settlement.preview') }}">
                            @csrf
                            <div class="mb-3">
                                <label for="year" class="form-label">{{ __('Year') }}</label>
                                <input type="text" class="form-control" id="year" name="year" value="{{ date('Y') }}" required>
                            </div>
                            <div class="mb-3">
                                <label for="quarter" class="form-label">{{ __('Quarter') }}</label>
                                <select class="form-select" id="quarter" name="quarter" required>
                                    <option value="1">Q1</option>
                                    <option value="2">Q2</option>
                                    <option value="3">Q3</option>
                                    <option value="4">Q4</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="minimum" class="form-label">{{ __('Minimum Payable Amount') }}</label>
                                <div class="form-group">
                                    <div class="input-group">
                                        <div class="input-group-text">{{ __('Rp') }}</div>
                                        <input type="text" class="form-control" id="minimum" name="minimum" value="10000" required>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3 form-check">
                                <input class="form-check-input" type="checkbox" id="include_carryover" name="include_carryover" value="1" checked>
                                <label class="form-check-label" for="include_carryover">{{ __('Include Carry Over from the previous quarter') }}</label>
                            </div>
                            <div class="mb-3 form-check">
                                <input class="form-check-input" type="checkbox" id="allow_empty" name="allow_empty" value="1" checked>
                                <label class="form-check-label" for="allow_empty">{{ __('Include transactions with zero amount') }}</label>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer border-top-0">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-primary" form="generate-transaction-form">{{ __('Get Data') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endcan
@endpush
@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <link href="{{ URL::asset('build/plugins/select2/css/select2.min.css') }}" rel="stylesheet" />
    <link href="{{ asset('css/sf-contracts.css') }}?v={{ filemtime(public_path('css/sf-contracts.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/sf-settlements.css') }}?v={{ filemtime(public_path('css/sf-settlements.css')) }}" rel="stylesheet">
@endpush
@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/select2/js/select2.min.js') }}"></script>
    <script>
        function badge_transaction(status, merged, into) {
            if (status == 'pending') {
                return `@include('components.badge-settlement', [ 'status' => 'pending' ])`;
            } else if (status == 'transferred') {
                return `@include('components.badge-settlement', [ 'status' => 'transferred' ])`;
            } else if (status == 'carried_over' && merged) {
                const tag = (s) => ({ pending: 'bg-warning text-dark', transferred: 'bg-success text-light', carried_over: 'bg-danger text-light' }[s] || 'bg-secondary');
                const label = (s) => ({ pending: @json(__('Pending')), transferred: @json(__('Transferred')), carried_over: @json(__('Carried Over')) }[s] || s);
                // The destination's own row already shows "Carried Over", so only paid / waiting destinations get a badge.
                const paid = into && into.status != 'carried_over' ? ` <span class="badge ${tag(into.status)}">${label(into.status)}</span>` : '';
                const to = into ? ` <small class="text-muted">&rarr; ${$('<i>').text(into.label).html()}</small>${paid}` : '';
                return `<span class="text-nowrap"><span class="badge bg-secondary">${@json(__('Merged'))}</span>${to}</span>`;
            } else if (status == 'carried_over') {
                return `@include('components.badge-settlement', [ 'status' => 'carried_over' ])`;
            } else {
                return `<span class="badge bg-secondary">${status}</span>`;
            }
        }

        function deleteTransaction(id) {
            $('#delete-transaction-form').attr(
                'action',
                "{{ route('admin.releases.settlement.destroy', ':id') }}".replace(':id', id)
            );
            $('#delete-transaction-modal').modal('show');
        }

        @can('delete-transactions')
            const selectedTransactionIds = new Set();

            function updateSelectedTransactionsUi() {
                const count = selectedTransactionIds.size;
                $('#delete-selected-transactions').prop('disabled', count === 0);
                $('#selected-transaction-count').text(`(${count})`);
                $('#selected-transaction-confirm-count').text(count);
            }
        @endcan

        $(document).ready(function() {

            // Type to find a user; select2 matches any part of the name.
            $('#userid').select2({ width: '100%', language: { noResults: () => @json(__('No users found')) } })
                .on('select2:open', () => document.querySelector('.select2-container--open .select2-search__field')?.focus());

            $('#export-report').submit(function(e) {
                e.preventDefault();

                $('#export-report input[name=year]').val($('#filter-report select[name=year]').val());
                $('#export-report input[name=quarter]').val($('#filter-report select[name=quarter]').val());
                $('#export-report input[name=status]').val($('#filter-report select[name=status]').val());
                $('#export-report input[name=userid]').val($('#filter-report select[name=userid]').val());
                this.submit();
            });

            const transactionsTable = $('#rows-table').DataTable({
                ajax: {
                    url: "{{ route('admin.releases.settlement.get_data') }}",
                    dataSrc: function(json) {
                        $('#export-year').val($('#filter-report select[name=year]').val());
                        $('#export-quarter').val($('#filter-report select[name=quarter]').val());
                        $('#export-status').val($('#filter-report select[name=status]').val());
                        $('#export-userid').val($('#filter-report select[name=userid]').val());

                        return json.results;
                    },
                    data: function(d) {
                        d.year      = $('#year').val();
                        d.quarter   = $('#quarter').val();
                        d.status    = $('#status').val();
                        d.userid    = $('#userid').val();
                    },
                    dataSrc: function(json) {
                        $('#sum-total').text(json.sum_total);
                        $('#sum-aggregator').text(json.sum_aggregator);
                        $('#sum-client').text(json.sum_client);
                        return json.results;
                    },
                },
                columns: [
                    @can('delete-transactions')
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        className: 'transaction-select-column',
                        render: function(data, type, row) {
                            if (type !== 'display' || row.status === 'transferred') return '';
                            return `<input type="checkbox" class="transaction-row-select" value="${row.id}" aria-label="Select transaction">`;
                        }
                    },
                    @endcan
                    { data: "profile_name", render: (name) => $('<b>').text(name ?? '').prop('outerHTML') },
                    { data: "year" },
                    {
                        data: "quarter",
                        render: {
                            display: function(data, type, row) {
                                return `Q${data}` + (row.follow_up ? ' <span class="badge bg-warning text-dark">Susulan</span>' : '');
                            },
                            sort: function(data, type, row) {
                                return data;
                            }
                        }
                    },
                    {
                        data: "total",
                        render: {
                            display: function(data, type, row) {
                                return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 0 }).format(data);

                            },
                            sort: function(data, type, row) {
                                return data;
                            }
                        }
                    },
                    {
                        render: function(data, type, row) {
                            return badge_transaction(row.status, row.merged, row.merged_into);
                        }
                    },
                    {
                        data: "created_at",
                        render: {
                            display: function(data, type, row) {
                                return row.created_at ? new Date(row.created_at).toLocaleDateString(document.documentElement.lang || 'id', { month: 'short', day: 'numeric', year: 'numeric' }) : '-';

                            },
                            sort: function(data, type, row) {
                                return data;
                            }
                        }
                    },
                    {
                        render: function(data, type, row) {
                            var url = "{{ route('admin.releases.settlement.show', ':id') }}".replace(':id', row.id);
                            var action = `<a href="${url}" class="kt-btn st-open">Open</a>`;
                            @can('delete-transactions')
                                if (row.status !== 'transferred') {
                                    action += `<button type="button" class="kt-btn st-delete" onclick="deleteTransaction(${row.id})">{{ __('Delete') }}</button>`;
                                }
                            @endcan
                            return '<div class="kt-acts">' + action + '</div>';
                        }
                    },
                ],
                autoWidth: false,
                dom: '<"st-tools"lf><"kt-scroll"t><"kt-foot"ip>',
                language: { searchPlaceholder: @json(__('Search transactions...')) },
            });

            $('#filter-report').on('submit', function(e) {
                e.preventDefault();
                @can('delete-transactions')
                    selectedTransactionIds.clear();
                    updateSelectedTransactionsUi();
                @endcan
                $('#rows-table').DataTable().ajax.reload();
            });

            @can('delete-transactions')
                $('#rows-table').on('change', '.transaction-row-select', function() {
                    const id = String(this.value);
                    this.checked ? selectedTransactionIds.add(id) : selectedTransactionIds.delete(id);
                    updateSelectedTransactionsUi();
                });

                $('#select-all-transactions').on('change', function() {
                    const checked = this.checked;
                    $('#rows-table .transaction-row-select').each(function() {
                        this.checked = checked;
                        const id = String(this.value);
                        checked ? selectedTransactionIds.add(id) : selectedTransactionIds.delete(id);
                    });
                    updateSelectedTransactionsUi();
                });

                $('#rows-table').on('draw.dt', function() {
                    $('#rows-table .transaction-row-select').each(function() {
                        this.checked = selectedTransactionIds.has(String(this.value));
                    });
                    const eligible = $('#rows-table .transaction-row-select');
                    $('#select-all-transactions').prop('checked', eligible.length > 0 && eligible.length === eligible.filter(':checked').length);
                });

                $('#delete-selected-transactions').on('click', function() {
                    if (!selectedTransactionIds.size) return;
                    const inputs = [...selectedTransactionIds].map(id => `<input type="hidden" name="ids[]" value="${id}">`).join('');
                    $('#selected-transaction-inputs').html(inputs);
                    $('#delete-selected-transactions-modal').modal('show');
                });
            @endcan
        });
    </script>
@endpush
