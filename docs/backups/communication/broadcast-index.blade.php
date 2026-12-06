@extends('layouts.app')
@section('title')
Broadcast Messages
@endsection
@section('header')
    <div class="bc-top">
        <div>
            <h1>{{ __('Broadcast Messages') }}</h1>
            <p>{{ __('Send updates, announcements and important information to your Soundfresh community.') }}</p>
        </div>
        @can('broadcast')
            <a href="{{ route('admin.broadcast.create') }}" class="bc-btn bc-btn--main">
                <span class="material-icons-outlined">add_circle_outline</span>
                {{ __('Create Broadcast') }}
            </a>
        @endcan
    </div>
@endsection
@section('content')
    <div class="bc">
        <div class="bc-tiles">
            <div class="bc-tile bc-tile--total"><span class="bc-ico"><i class="material-icons-outlined">campaign</i></span><span><strong>{{ number_format($broadcastSummary['total']) }}</strong><small>{{ __('Total Broadcasts') }}</small></span></div>
            <div class="bc-tile bc-tile--sent"><span class="bc-ico"><i class="material-icons-outlined">send</i></span><span><strong>{{ number_format($broadcastSummary['sent']) }}</strong><small>{{ __('Sent') }}</small></span></div>
            <div class="bc-tile bc-tile--draft"><span class="bc-ico"><i class="material-icons-outlined">draft</i></span><span><strong>{{ number_format($broadcastSummary['draft']) }}</strong><small>{{ __('Drafts') }}</small></span></div>
        </div>
        <div class="bc-panel">
            <div class="bc-bar">
                <h2>{{ __('Message history') }}</h2>
                <input type="search" id="bc-search" class="bc-search" placeholder="{{ __('Search subject or creator') }}" aria-label="{{ __('Search subject or creator') }}">
            </div>
            <table class="bc-grid" id="broadcast-table">
                <thead>
                    <tr>
                        <th>{{ __('Subject') }}</th>
                        <th>{{ __('Created By') }}</th>
                        <th>{{ __('Recipients') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Date') }}</th>
                        <th><span class="visually-hidden">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
@endsection

@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <link href="{{ URL::asset('css/sf-broadcast.css') }}?v={{ filemtime(public_path('css/sf-broadcast.css')) }}" rel="stylesheet" />
@endpush

@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    @php
        $bcText = [
            'recipients' => __('recipients'),
            'manual' => __('selected manually'),
            'except' => __('except :n accounts'),
            'sent' => __('Sent'),
            'sending' => __('Sending…'),
            'draft' => __('Draft'),
            'view' => __('View'),
            'edit' => __('Edit'),
            'delete' => __('Delete'),
            'confirm' => __('Delete this broadcast? This cannot be undone.'),
            'info' => __('Showing _START_–_END_ of _TOTAL_'),
            'empty' => __('No broadcasts found'),
            'none' => __('No broadcasts found'),
        ];
        $bcLocale = str_replace('_', '-', app()->getLocale());
    @endphp
    <script>
        const bcText = @json($bcText);
        const bcLocale = @json($bcLocale);
        const bcCanManage = @json(auth()->user()->can('broadcast'));
        const bcCsrf = @json(csrf_token());
        const bcNum = new Intl.NumberFormat(bcLocale);
        const bcEsc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

        $(document).ready(function() {
            const table = $('#broadcast-table').DataTable({
                processing: true,
                serverSide: true,
                ajax: "{{ route('admin.broadcast.get_data') }}",
                pageLength: 10,
                lengthChange: false,
                searching: true,
                dom: 't<"bc-foot"ip>',
                order: [[4, 'desc']], // Sort by date descending
                language: { info: bcText.info, infoEmpty: '', infoFiltered: '', emptyTable: bcText.empty, zeroRecords: bcText.empty,
                    paginate: { previous: '‹', next: '›' } },
                columns: [
                    {
                        data: 'subject',
                        render: (data, type, row) => '<a class="bc-subj" href="/admin/broadcast/' + Number(row.id) + '">' + bcEsc(data) + '</a>'
                    },
                    {
                        data: 'creator_name',
                        render: data => '<span class="bc-by"><span class="bc-av">' + bcEsc(String(data || '?').trim().charAt(0).toUpperCase()) + '</span>' + bcEsc(data) + '</span>'
                    },
                    {
                        data: 'recipient_count',
                        render: function(data, type, row) {
                            let note = '';
                            if (row.excluded_count > 0) {
                                note = row.selection_mode === 'include'
                                    ? bcText.manual
                                    : bcText.except.replace(':n', bcNum.format(row.excluded_count));
                            }
                            return '<span class="bc-rcp">' + bcNum.format(data) + ' ' + bcEsc(bcText.recipients) + (note ? '<small>' + bcEsc(note) + '</small>' : '') + '</span>';
                        }
                    },
                    {
                        data: 'status',
                        render: function(data) {
                            if (data === 'sent') return '<span class="bc-chip bc-chip--sent">' + bcEsc(bcText.sent) + '</span>';
                            if (data === 'pending') return '<span class="bc-chip bc-chip--pend">' + bcEsc(bcText.sending) + '</span>';
                            return '<span class="bc-chip bc-chip--draft">' + bcEsc(bcText.draft) + '</span>';
                        }
                    },
                    {
                        data: 'created_at',
                        render: data => data ? '<span class="bc-date">' + bcEsc(new Date(data.replace(' ', 'T')).toLocaleString(bcLocale, {
                            day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit'
                        })) + '</span>' : '-'
                    },
                    {
                        data: null,
                        orderable: false,
                        render: function(data, type, row) {
                            const id = Number(row.id);
                            let buttons = '<a href="/admin/broadcast/' + id + '" class="bc-btn">' + bcEsc(bcText.view) + '</a>';
                            if (bcCanManage && row.status === 'draft') {
                                buttons += '<a href="/admin/broadcast/' + id + '/edit" class="bc-btn">' + bcEsc(bcText.edit) + '</a>';
                                buttons += '<button type="button" class="bc-btn bc-btn--danger" onclick="deleteBroadcast(' + id + ')">' + bcEsc(bcText.delete) + '</button>';
                            }
                            return '<div class="bc-acts">' + buttons + '</div>';
                        }
                    }
                ]
            });
            let timer;
            $('#bc-search').on('input', function() {
                clearTimeout(timer);
                const v = this.value;
                timer = setTimeout(() => table.search(v).draw(), 300);
            });
        });

        function deleteBroadcast(id) {
            if (!confirm(bcText.confirm)) return;
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '/admin/broadcast/' + id;
            [['_token', bcCsrf], ['_method', 'DELETE']].forEach(([name, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden'; input.name = name; input.value = value;
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
        }
    </script>
@endpush
