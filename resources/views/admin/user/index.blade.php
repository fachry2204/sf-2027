@extends('layouts.app')
@section('title')
User Management
@endsection
@section('header')
    <div class="um-top">
        <div>
            <h4 class="mb-1 fs-2">{{ __('User Management') }}</h4>
            <p class="mb-0">{{ __('Manage and monitor Soundfresh users from sign up to verified creators.') }}</p>
        </div>
        <form action="{{ route('admin.users.export') }}" method="POST" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-outline-primary user-export-button">
                <i class="material-icons-outlined">download</i>
                {{ __('Export Users') }}
            </button>
        </form>
    </div>
@endsection
@section('content')
    <div class="um-tiles" id="user-summary-cards">
        <button type="button" class="um-tile um-tile--all is-active" data-user-filter="all">
            <span class="um-ico"><i class="material-icons-outlined">groups</i></span>
            <strong>{{ number_format($userSummary['total']) }}</strong>
            <small>{{ __('Total Users') }}</small>
        </button>
        <button type="button" class="um-tile um-tile--pending" data-user-filter="pending">
            <span class="um-ico"><i class="material-icons-outlined">schedule</i></span>
            <strong>{{ number_format($userSummary['pending']) }}</strong>
            <small>{{ __('Pending Verification') }}</small>
        </button>
        <button type="button" class="um-tile um-tile--verified" data-user-filter="verified">
            <span class="um-ico"><i class="material-icons-outlined">task_alt</i></span>
            <strong>{{ number_format($userSummary['verified']) }}</strong>
            <small>{{ __('Verified') }}</small>
        </button>
        <button type="button" class="um-tile um-tile--incomplete" data-user-filter="incomplete">
            <span class="um-ico"><i class="material-icons-outlined">assignment_late</i></span>
            <strong>{{ number_format($userSummary['incomplete']) }}</strong>
            <small>{{ __('Incomplete Profile') }}</small>
        </button>
        <button type="button" class="um-tile um-tile--duplicate" data-user-filter="duplicate">
            <span class="um-ico"><i class="material-icons-outlined">content_copy</i></span>
            <strong>{{ number_format($userSummary['duplicate_ktp']) }}</strong>
            <small>{{ __('Duplicate KTP') }}</small>
        </button>
    </div>
    <div class="user-table-shell">
        <div class="user-table-titlebar">
            <div><i class="material-icons-outlined">group</i><strong id="user-table-title">{{ __('All Users') }}</strong></div>
            <label class="visually-hidden" for="user-status-filter">{{ __('Account status') }}</label>
            <select id="user-status-filter" class="form-select form-select-sm w-auto" aria-label="{{ __('Account status') }}">
                <option value="all">{{ __('All status') }}</option>
                <option value="pending">{{ __('Pending') }}</option>
                <option value="needs_revision">{{ __('Needs Revision') }}</option>
                <option value="verified">{{ __('Verified') }}</option>
                <option value="blocked">{{ __('Blocked') }}</option>
                <option value="incomplete">{{ __('Incomplete Profile') }}</option>
                <option value="duplicate">{{ __('Duplicate KTP') }}</option>
            </select>
        </div>
        <div class="table-responsive">
        <table class="table table-striped" id="customer-table" style="width:100%; vertical-align: middle">
            <thead>
                <tr>
                    <th>{{ __('Name') }}</th>
                    <th>Email</th>
                    <th>{{ __('Contact') }}</th>
                    <th>{{ __('Registration Date') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Action') }}</th>
                    <th>{{ __('Duplicate KTP') }}</th>
                </tr>
            </thead>
        </table>
        </div>
    </div>
@endsection
@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <style>
        .user-table-shell{overflow:hidden;border:1px solid #27618f;border-radius:.8rem;background:rgba(22,22,22,.8)}.user-table-titlebar{display:flex;align-items:center;justify-content:space-between;padding:.85rem 1rem;border-bottom:1px solid #285f8d;background:#202020}.user-table-titlebar>div{display:flex;align-items:center;gap:.55rem;color:#f2f8ff}.user-table-titlebar .material-icons-outlined{color:#75bdff;font-size:20px}.user-table-titlebar strong{font-size:.92rem}.user-table-shell .dataTables_wrapper{padding:1rem}.user-table-shell .dataTables_filter input,.user-table-shell .dataTables_length select{color:#edf6ff;background:#121212;border-color:#356e9f;border-radius:.4rem}.user-table-shell .dataTables_filter input{min-width:220px}#customer-table{margin-top:.55rem!important;color:#eaf5ff;border-color:#234d73}#customer-table thead th{color:#d3e8ff;background:rgba(39,39,39,.76);border-bottom-color:#3972a0;font-size:.8rem;letter-spacing:.01em;white-space:nowrap}#customer-table td{padding:.78rem .55rem;vertical-align:middle;border-color:#234d73}#customer-table tbody tr:hover{background:rgba(37,94,143,.19)}#customer-table td:first-child{font-weight:700;color:#fff}#customer-table .badge{padding:.42em .65em;border-radius:999px;font-size:.73rem}#customer-table .btn{padding:.35rem .65rem;border-radius:.4rem;font-size:.78rem;font-weight:700}
        html[data-bs-theme] body .um-top{display:flex;align-items:center;justify-content:space-between;gap:1rem;margin-bottom:1.25rem}
        html[data-bs-theme] body .um-top h4{font-weight:800;letter-spacing:-.02em}
        .um-top p{color:#64748b;margin:0}
        .user-export-button{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;font-weight:700;white-space:nowrap}
        .um-tiles{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:1.25rem}
        html[data-bs-theme] body .um-tile{display:grid;grid-template-columns:40px minmax(0,1fr);align-items:center;gap:10px 12px;padding:16px;text-align:left;background:#fff;border:1px solid #e8e8e8;border-radius:16px;box-shadow:0 6px 18px rgba(15,23,42,.06);transition:transform .18s ease,border-color .18s ease}
        html[data-bs-theme="dark"] body .um-tile{background:#15171c;border-color:#292b31}
        html[data-bs-theme] body .um-tile:hover{transform:translateY(-2px)}
        html[data-bs-theme] body .um-tile.is-active{border-color:#ff9629;box-shadow:0 0 0 2px rgba(255,150,41,.3)}
        .um-ico{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:rgba(255,150,41,.14);color:#ff9629}
        html[data-bs-theme] body .um-tile strong{font-size:28px;font-weight:800;line-height:1;color:#0f172a;text-align:right}
        html[data-bs-theme="dark"] body .um-tile strong{color:#f4f4f5}
        html[data-bs-theme] body .um-tile small{grid-column:1 / -1;font-size:13px;font-weight:600;color:#64748b}
        html[data-bs-theme="dark"] body .um-tile small{color:#a1a7b3}
        #customer-table .um-same{margin-top:4px;font-size:12px;font-weight:500;color:#64748b;max-width:320px}
        html[data-bs-theme="dark"] #customer-table .um-same{color:#a1a7b3}
        .um-same b{display:inline-block;margin-right:4px;padding:0 8px;border-radius:999px;background:rgba(237,48,36,.12);color:#d92b20}
        @media(prefers-reduced-motion:reduce){html[data-bs-theme] body .um-tile{transition:none}}
        @media(max-width:1199px){.um-tiles{grid-template-columns:repeat(3,minmax(0,1fr))}}
        @media(max-width:700px){.um-top{flex-direction:column;align-items:stretch!important}.um-tiles{grid-template-columns:repeat(2,minmax(0,1fr))}.user-table-shell .dataTables_wrapper{padding:.65rem}}
    </style>
@endpush
@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/dayjs@1/dayjs.min.js"></script>
    <script type="application/json" id="json-customers">@json($customers)</script>
    <script>
        $(document).ready(function() {
            let activeUserFilter = 'all';
            // DataTables renders strings as HTML; names, emails and phones are typed by users.
            const esc = value => $('<div>').text(value ?? '').html();
            const filterLabels = {
                all: @json(__('All Users')),
                pending: @json(__('Pending Verification')),
                verified: @json(__('Verified Users')),
                needs_revision: @json(__('Needs Revision')),
                blocked: @json(__('Blocked Users')),
                incomplete: @json(__('Incomplete Profile')),
                duplicate: @json(__('Duplicate KTP'))
            };

            $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
                if (settings.nTable.id !== 'customer-table' || activeUserFilter === 'all') return true;
                const row = settings.aoData[dataIndex]._aData;
                if (activeUserFilter === 'incomplete') return !row.profile.is_profile_complete;
                if (activeUserFilter === 'duplicate') return row.profile.is_ktp_duplicate;
                return row.profile.status === activeUserFilter;
            });

            const customers = JSON.parse(document.getElementById('json-customers').textContent);
            const groups = {};
            customers.filter(c => c.profile.duplicate_group).forEach(c => (groups[c.profile.duplicate_group] ??= []).push(c));
            const sameKtp = row => {
                const others = groups[row.profile.duplicate_group].filter(c => c.id !== row.id);
                const links = others.slice(0, 3).map(c => `<a href="${"{{ route('admin.users.show', ':id') }}".replace(':id', c.id)}">${esc(c.profile.full_name)}</a>`).join(', ');
                const more = others.length > 3 ? ` +${others.length - 3}` : '';
                return `<div class="um-same"><b>${@json(__('Group'))} ${row.profile.duplicate_group}</b> ${@json(__('Same KTP as'))}: ${links}${more}</div>`;
            };

            const customerTable = $('#customer-table').DataTable({
                data: customers,
                order: [[3, 'desc']],
                columns: [
                    { render: function(data, type, row) {
                        const name = esc(row.profile.full_name);
                        return type === 'display' && row.profile.duplicate_group ? name + sameKtp(row) : name;
                    }},
                    { data: 'email', render: esc },
                    { render: function(data, type, row) {
                        const phone = row.profile.phone || '-';
                        const link = phone.startsWith('08') ? '62' + phone.slice(1) : phone;
                        const whatsapp = phone !== '-' ? `<a href="https://wa.me/${encodeURIComponent(link)}" class="fs-4" target="_blank" rel="noopener"><i class='bx bxl-whatsapp'></i></a>` : '';
                        return `<div class="text-nowrap">${esc(phone)} ${whatsapp}</div>`;
                    }},
                    {
                        data: 'created_at',
                        className: 'text-nowrap',
                        render: function(data, type, row) {
                            if (type === 'display' || type === 'filter') {
                                return dayjs(data).format('DD MMM YYYY');
                            }
                            return data; // for sorting and type !== 'display'
                        }
                    },
                    {
                        render: function(data, type, row) {
                        switch (row.profile.status) {
                            case 'verified':
                                return `<span class="badge bg-success">{{ __('Verified') }}</span>`;
                            case 'pending':
                                return `<span class="badge bg-warning">{{ __('Pending') }}</span>`;
                            case 'needs_revision':
                                return `<span class="badge bg-info text-dark">Needs Revision</span>`;
                            case 'blocked':
                                return `<span class="badge bg-danger">{{ __('Blocked') }}</span>`;
                            default:
                                return `<span class="badge bg-grd-royal">Unknown</span>`;
                        }
                    }},
                    { render: function(data, type, row) {
                        var link = "{{ route('admin.users.show', ':id') }}".replace(':id', row.id);
                        return `<div class="actions"><a href="${link}" class="btn btn-sm btn-outline-primary">{{ __('View') }}</a>`;
                            // <a href="#" class="btn btn-sm btn-outline-danger">{{ __('Delete') }}</a></div>
                    }},
                    { data: 'profile.duplicate_group', visible: false, defaultContent: '' }
                ]
            });

            $('#user-summary-cards').on('click', '.um-tile', function() {
                activeUserFilter = this.dataset.userFilter;
                $('#user-status-filter').val(activeUserFilter);
                $('.um-tile').removeClass('is-active');
                $(this).addClass('is-active');
                $('#user-table-title').text(filterLabels[activeUserFilter]);
                customerTable.order(activeUserFilter === 'duplicate' ? [[6, 'asc'], [3, 'desc']] : [[3, 'desc']]).draw();
            });
            $('#admin-table').DataTable();
            $('#user-status-filter').on('change', function() {
                activeUserFilter = this.value;
                $('.um-tile').removeClass('is-active').filter(`[data-user-filter="${activeUserFilter}"]`).addClass('is-active');
                $('#user-table-title').text(filterLabels[activeUserFilter]);
                customerTable.order(activeUserFilter === 'duplicate' ? [[6, 'asc'], [3, 'desc']] : [[3, 'desc']]).draw();
            });
        });
    </script>
@endpush
