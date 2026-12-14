@extends('layouts.app')
@section('title')
{{ __('Log Activity') }}
@endsection
@section('header')
    <div class="lg-top">
        <div>
            <h1>{{ __('Log Activity') }}</h1>
            <p>{{ __('Pantau tindakan penting pada sistem dan buka baris untuk melihat detailnya.') }}</p>
        </div>
        @can('delete-logs')
            <form method="POST" action="{{ route('admin.logactivity.clear') }}" data-confirm="{{ __('Delete all :n log entries? This cannot be undone.', ['n' => number_format($activitySummary['total'])]) }}" onsubmit="return confirm(this.dataset.confirm)">
                @csrf
                @method('DELETE')
                <button type="submit" class="lg-clear" @disabled(! $activitySummary['total'])><i class="material-icons-outlined">delete_sweep</i> {{ __('Delete all logs') }}</button>
            </form>
        @endcan
    </div>
@endsection
@section('content')
    @if (session('status'))<p class="alert alert-success" role="status">{{ session('status') }}</p>@endif
    <div class="lg-grid">
        @foreach ([
            ['today', __('Aktivitas hari ini'), 'today'],
            ['this_week', __('Minggu ini'), 'date_range'],
            ['total', __('Total aktivitas'), 'storage'],
            ['attention', __('Perlu perhatian'), 'priority_high'],
        ] as [$key, $label, $icon])
            <div class="lg-tile"><i class="material-icons-outlined">{{ $icon }}</i><div><small>{{ $label }}</small><strong>{{ number_format($activitySummary[$key]) }}</strong></div></div>
        @endforeach
    </div>

    <section class="lg-wrap">
        <div class="lg-bar">
            <p>{{ __('Klik baris untuk detail') }}</p>
            <label><input type="checkbox" class="form-check-input" id="lg-only"> {{ __('Only errors and warnings') }}</label>
        </div>
        <div class="table-responsive">
            <table class="table" id="logactivity-table">
                <thead>
                    <tr><th>{{ __('Level') }}</th><th>{{ __('What happened') }}</th><th>{{ __('Pengguna') }}</th><th>{{ __('Waktu') }}</th></tr>
                </thead>
            </table>
        </div>
    </section>

    <div class="modal fade" id="logDetailsModal" tabindex="-1" aria-labelledby="logDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="logDetailsModalLabel">{{ __('Log Details') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body" id="logDetailsContent"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                </div>
            </div>
        </div>
    </div>
@endsection
@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <style>
        html[data-bs-theme] body.sf-app .lg-top { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:flex-end; gap:16px; margin-bottom:18px; }
        html[data-bs-theme] body.sf-app .lg-top h1 { margin:0; font-size:1.7rem; font-weight:800; color:var(--ds-text) !important; }
        html[data-bs-theme] body.sf-app .lg-top p { margin:4px 0 0; color:var(--ds-text-2) !important; }
        html[data-bs-theme] body.sf-app .lg-clear { display:inline-flex; align-items:center; gap:6px; min-height:44px; padding:0 16px; border-radius:12px; font-weight:700; background:transparent; color:#dc2626; border:1px solid rgba(220,38,38,.45); }
        html[data-bs-theme] body.sf-app .lg-clear:disabled { opacity:.45; }
        html[data-bs-theme] body.sf-app .lg-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:14px; margin-bottom:16px; }
        html[data-bs-theme] body.sf-app .lg-tile, html[data-bs-theme] body.sf-app .lg-wrap { background:var(--ds-surface); border:1px solid var(--ds-line); border-radius:14px; box-shadow:var(--ds-e1); }
        html[data-bs-theme] body.sf-app .lg-tile { display:flex; align-items:center; gap:12px; padding:16px; }
        html[data-bs-theme] body.sf-app .lg-tile small { display:block; color:var(--ds-text-2) !important; }
        html[data-bs-theme] body.sf-app .lg-tile strong { font-size:1.5rem; color:var(--ds-text) !important; }
        html[data-bs-theme] body.sf-app .lg-wrap { padding:8px 14px 14px; }
        html[data-bs-theme] body.sf-app .lg-bar { display:flex; flex-wrap:wrap; justify-content:space-between; gap:8px; padding:8px 4px; color:var(--ds-text-2); }
        html[data-bs-theme] body.sf-app .lg-bar p { margin:0; }
        html[data-bs-theme] body.sf-app .lg-wrap tbody tr { cursor:pointer; }
        html[data-bs-theme] body.sf-app .lg-wrap tbody td { vertical-align:top; color:var(--ds-text) !important; }
        html[data-bs-theme] body.sf-app .lg-plain { display:block; font-weight:700; color:var(--ds-text) !important; }
        html[data-bs-theme] body.sf-app .lg-tech { display:block; font-size:.78rem; color:var(--ds-text-2) !important; overflow-wrap:anywhere; }
        html[data-bs-theme] body.sf-app .lg-level { display:inline-block; padding:4px 9px; border-radius:8px; font-size:.75rem; font-weight:800; white-space:nowrap; }
        html[data-bs-theme] body.sf-app .lg-level.is-error { background:rgba(220,38,38,.14); color:#dc2626 !important; }
        html[data-bs-theme] body.sf-app .lg-level.is-warning { background:rgba(234,179,8,.18); color:#a16207 !important; }
        html[data-bs-theme] body.sf-app .lg-level.is-info { background:rgba(59,130,246,.14); color:#2563eb !important; }
        html[data-bs-theme="dark"] body.sf-app .lg-level.is-error { color:#fca5a5 !important; }
        html[data-bs-theme="dark"] body.sf-app .lg-level.is-warning { color:#fde047 !important; }
        html[data-bs-theme="dark"] body.sf-app .lg-level.is-info { color:#93c5fd !important; }
        #logDetailsContent dt { margin-top:10px; }
        #logDetailsContent pre { max-height:300px; overflow:auto; white-space:pre-wrap; overflow-wrap:anywhere; font-size:.8rem; padding:10px; border:1px solid var(--ds-line); border-radius:8px; }
    </style>
@endpush
@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    <script>
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
        const levelBadge = (level) => {
            const l = String(level || 'info').toLowerCase();
            const [kind, label] = ['emergency', 'alert', 'critical', 'error'].includes(l) ? ['error', @json(__('Failed'))]
                : (l === 'warning' ? ['warning', @json(__('Warning'))] : ['info', @json(__('Info'))]);
            return `<span class="lg-level is-${kind}">${esc(label)}</span>`;
        };
        const when = (d) => d ? new Date(d).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-';

        $(document).ready(function () {
            // Directly under <body>, or the backdrop covers the popup.
            const modal = document.getElementById('logDetailsModal');
            document.body.append(modal);

            const table = $('#logactivity-table').DataTable({
                processing: true,
                serverSide: true,
                ajax: { url: "{{ route('admin.logactivity.get_data') }}", data: (d) => { d.attention = $('#lg-only').prop('checked') ? 1 : 0; } },
                pageLength: 10,
                lengthChange: false,
                order: [[3, 'desc']],
                language: {
                    search: @json(__('Search') . ':'),
                    processing: @json(__('Loading...')),
                    zeroRecords: @json(__('No log entries.')),
                    emptyTable: @json(__('No log entries.')),
                    info: @json(__('Showing _START_–_END_ of _TOTAL_')),
                    infoEmpty: '',
                    infoFiltered: '',
                    paginate: { previous: '‹', next: '›' },
                },
                columns: [
                    { data: 'level', render: levelBadge },
                    { data: 'message', render: (data, type, row) => `<span class="lg-plain">${esc(row.plain)}</span>` + (row.plain === data ? '' : `<span class="lg-tech">${esc(String(data).slice(0, 140))}</span>`) },
                    { data: 'user_name', render: (data) => esc(data === 'SYSTEM' ? @json(__('System')) : data) },
                    { data: 'created_at', render: (data) => esc(when(data)) },
                ],
            });
            $('#lg-only').on('change', () => table.ajax.reload());

            $('#logactivity-table tbody').on('click', 'tr', function () {
                const row = table.row(this).data();
                if (!row) return;
                bootstrap.Modal.getOrCreateInstance(modal).show();
                $('#logDetailsContent').text(@json(__('Loading...')));
                $.getJSON("{{ route('admin.logactivity.show', ':id') }}".replace(':id', row.id))
                    .done((res) => { $('#logDetailsContent').html(details(res.data, row)); })
                    .fail(() => { $('#logDetailsContent').text(@json(__('Failed to load log details.'))); });
            });
        });

        // Everything is escaped: messages and context can carry text typed by users.
        function details(log, row) {
            let context = log.context;
            try { if (typeof context === 'string') context = JSON.parse(context); } catch (e) { /* plain text */ }
            const block = (v) => typeof v === 'object' || String(v).length > 120 ? `<pre>${esc(typeof v === 'object' ? JSON.stringify(v, null, 2) : v)}</pre>` : esc(v);
            const pairs = [
                [@json(__('What happened')), esc(row.plain)],
                [@json(__('Waktu')), esc(when(log.created_at))],
                [@json(__('Pengguna')), esc(row.user_name)],
                [@json(__('Technical message')), block(log.message || '-')],
                ...(context && typeof context === 'object' ? Object.entries(context) : (context ? [['context', context]] : [])).map(([k, v]) => [esc(k), v === null ? '-' : block(v)]),
            ];
            return levelBadge(log.level) + '<dl class="mb-0">' + pairs.map(([k, v]) => `<dt>${k}</dt><dd class="mb-0">${v}</dd>`).join('') + '</dl>';
        }
    </script>
@endpush
