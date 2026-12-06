@extends('layouts.app')
@section('title')
{{ __('Announcements') }}
@endsection
@section('content')
<div class="bc cm">
    @include('admin.communication._top', ['active' => 'announcement'])

    <div class="bc-tiles cm-tiles4">
        <div class="bc-tile bc-tile--total"><span class="bc-ico"><i class="material-icons-outlined">push_pin</i></span><span><strong>{{ number_format($announcementSummary['total']) }}</strong><small>{{ __('Total pengumuman') }}</small></span></div>
        <div class="bc-tile bc-tile--active"><span class="bc-ico"><i class="material-icons-outlined">check_circle</i></span><span><strong>{{ number_format($announcementSummary['active']) }}</strong><small>{{ __('Sedang aktif') }}</small></span></div>
        <div class="bc-tile bc-tile--sched"><span class="bc-ico"><i class="material-icons-outlined">schedule</i></span><span><strong>{{ number_format($announcementSummary['scheduled']) }}</strong><small>{{ __('Terjadwal') }}</small></span></div>
        <div class="bc-tile bc-tile--old"><span class="bc-ico"><i class="material-icons-outlined">inventory_2</i></span><span><strong>{{ number_format($announcementSummary['expired']) }}</strong><small>{{ __('Sudah berakhir') }}</small></span></div>
    </div>

    <div class="bc-panel">
        <div class="bc-bar">
            <h2>{{ __('Daftar pengumuman') }}</h2>
            <input type="search" id="bc-search" class="bc-search" placeholder="{{ __('Search title or creator') }}" aria-label="{{ __('Search title or creator') }}">
        </div>
        <table class="bc-grid" id="announcement-table">
            <thead>
                <tr>
                    <th>{{ __('Judul') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Mulai') }}</th>
                    <th>{{ __('Berakhir') }}</th>
                    <th>{{ __('Dibuat oleh') }}</th>
                    <th><span class="visually-hidden">{{ __('Aksi') }}</span></th>
                </tr>
            </thead>
        </table>
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <link href="{{ URL::asset('css/sf-broadcast.css') }}?v={{ filemtime(public_path('css/sf-broadcast.css')) }}" rel="stylesheet" />
    <link href="{{ URL::asset('css/sf-communication.css') }}?v={{ filemtime(public_path('css/sf-communication.css')) }}" rel="stylesheet" />
@endpush

@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    @php
        $text = [
            'untitled' => __('Untitled Announcement'), 'edit' => __('Edit'), 'delete' => __('Hapus'),
            'active' => __('Active'), 'scheduled' => __('Terjadwal'), 'ended' => __('Sudah berakhir'),
            'confirm' => __('Are you sure you want to delete this announcement?'),
            'info' => __('Showing _START_–_END_ of _TOTAL_'), 'empty' => __('No announcements found'),
        ];
        $locale = str_replace('_', '-', app()->getLocale());
    @endphp
    <script>
        const text = @json($text), locale = @json($locale), csrf = @json(csrf_token());
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const day = v => v ? new Date(v) : null;
        const fmt = v => v ? '<span class="bc-date">' + esc(day(v).toLocaleDateString(locale, { year: 'numeric', month: 'short', day: 'numeric' })) + '</span>' : '-';

        $(function () {
            const today = new Date(); today.setHours(0, 0, 0, 0);
            const table = $('#announcement-table').DataTable({
                processing: true, serverSide: true, ajax: @json(route('admin.announcement.get_data')),
                pageLength: 10, lengthChange: false, dom: 't<"bc-foot"ip>', order: [[2, 'desc']],
                language: { info: text.info, infoEmpty: '', infoFiltered: '', emptyTable: text.empty, zeroRecords: text.empty, paginate: { previous: '‹', next: '›' } },
                columns: [
                    { data: 'title', render: d => '<span class="bc-subj">' + esc(d || text.untitled) + '</span>' },
                    { data: null, orderable: false, render: (d, t, row) => {
                        const start = day(row.start_date), end = day(row.end_date);
                        const state = start > today ? ['sched', text.scheduled] : (end < today ? ['draft', text.ended] : ['active', text.active]);
                        return '<span class="bc-chip bc-chip--' + state[0] + '">' + esc(state[1]) + '</span>';
                    } },
                    { data: 'start_date', render: fmt },
                    { data: 'end_date', render: fmt },
                    { data: 'creator_name', render: d => '<span class="bc-by"><span class="bc-av">' + esc(String(d || '?').trim().charAt(0).toUpperCase()) + '</span>' + esc(d) + '</span>' },
                    { data: null, orderable: false, render: (d, t, row) => '<div class="bc-acts"><a href="/admin/announcement/' + Number(row.id) + '/edit" class="bc-btn">' + esc(text.edit) + '</a>'
                        + '<button type="button" class="bc-btn bc-btn--danger" data-delete="' + Number(row.id) + '">' + esc(text.delete) + '</button></div>' },
                ],
            });
            let timer;
            $('#bc-search').on('input', function () { clearTimeout(timer); const v = this.value; timer = setTimeout(() => table.search(v).draw(), 300); });
            $('#announcement-table').on('click', '[data-delete]', function () {
                if (!confirm(text.confirm)) return;
                const form = document.createElement('form');
                form.method = 'POST'; form.action = '/admin/announcement/' + Number(this.dataset.delete);
                [['_token', csrf], ['_method', 'DELETE']].forEach(([n, v]) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; form.appendChild(i); });
                document.body.appendChild(form); form.submit();
            });
        });
    </script>
@endpush
