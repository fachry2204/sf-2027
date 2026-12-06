{{-- v2 listing. Lists every record and links CRUD to the v2 pages; the v1
     listing does the same for the v1 pages. Delete here goes through the v2
     admin route. The DataTables source and the exports stay on their shared
     routes. Tab counts come from the recordsTotal each table already receives. --}}
@extends('layouts.app')
@section('title')
{{ __('All Publishing') }}
@endsection

@php
    // This page reads in Indonesian until the visitor picks a language.
    if (!request()->hasCookie(\App\Http\Middleware\SetLocale::COOKIE)) {
        app()->setLocale('id');
    }
    // Draft sits beside the page actions; the other stages are tabs, in the order the team works through them.
    $sections = [
        'pending' => ['Pending', 'hourglass_empty'],
        'review' => ['Under Review', 'overview'],
        // Admin-only stages inside status `review`.
        'process_upload' => [__('Process Upload'), 'pending_actions'],
        'uploading' => ['Uploading', 'cloud_upload'],
        'completed' => ['Completed', 'check_circle'],
        'rejected' => ['Rejected', 'cancel_presentation'],
        'all' => ['All Publishing', 'all_inclusive'],
        'draft' => ['Draft', 'description'],
    ];
    $active = array_key_exists((string) request('status'), $sections) ? request('status') : 'review';
@endphp

@section('content')
<div class="pb">
    <header class="pb-top">
        <div class="pb-intro">
            <h1>{{ __('All Publishing') }}</h1>
            <p>{{ __('Manage every music release being processed until it is live on digital platforms.') }}</p>
        </div>
        <div class="pb-actions">
            <button type="button" class="pb-outline" role="tab" id="pb-tab-draft" data-status="draft" aria-controls="pb-pane-draft" aria-selected="{{ $active === 'draft' ? 'true' : 'false' }}">
                <span class="material-icons-outlined" aria-hidden="true">description</span>{{ __('Draft') }}
            </button>
            {{-- Enabled here, unlike the v1 listing it was copied from: v2 has a working admin create flow.
                 Gated on create-publishing, which is the permission the route requires. --}}
            @can('create-publishing')
                <a href="{{ route('v2.admin.publishing.create') }}" class="pb-primary"><span class="material-icons-outlined" aria-hidden="true">add</span>{{ __('Create Publishing for User') }}</a>
            @endcan
        </div>
    </header>

    <div class="pb-box pb-tabs" role="tablist" aria-label="{{ __('Publishing status') }}">
        @foreach (\Illuminate\Support\Arr::except($sections, 'draft') as $key => [$name, $icon])
            <button type="button" role="tab" id="pb-tab-{{ $key }}" data-status="{{ $key }}" aria-controls="pb-pane-{{ $key }}" aria-selected="{{ $key === $active ? 'true' : 'false' }}">
                <span class="material-icons-outlined" aria-hidden="true">{{ $icon }}</span><span>{{ $name }}</span><span class="pb-count" aria-label="{{ __('Total') }}">0</span>
            </button>
        @endforeach
    </div>

    @foreach ($sections as $key => $section)
        <section class="pb-box pb-pane" role="tabpanel" id="pb-pane-{{ $key }}" aria-labelledby="pb-tab-{{ $key }}" @if($key !== $active) hidden @endif>
            <div class="pb-error" role="alert" hidden>
                <span class="material-icons-outlined" aria-hidden="true">error_outline</span>
                <p>{{ __('The publishing data could not be loaded.') }}</p>
                <button type="button" class="pb-outline">{{ __('Try again') }}</button>
            </div>
            <table class="table albums" id="{{ $key }}" style="width: 100%">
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
        </section>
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <link href="{{ asset('css/sf-publishing.css') }}?v={{ filemtime(public_path('css/sf-publishing.css')) }}" rel="stylesheet">
@endpush

@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    @php
        $config = [
            'source' => route('admin.publishing.get_data', ':status'),
            'view' => route('v2.admin.publishing.show', ':id'),
            'destroy' => auth()->user()->can('delete-publishing') ? route('v2.admin.publishing.destroy', ':id') : null,
            'text' => [
                'untitled' => __('Untitled Track'), 'view' => __('View'), 'delete' => __('Delete'),
                'search' => __('Search:'), 'placeholder' => __('Track title, artist or ISRC...'),
                'empty' => __('No data yet'), 'emptyHint' => __('There is no publishing in this category.'),
                'none' => __('No matching publishing'), 'noneHint' => __('Try a different search.'), 'loading' => __('Loading data...'),
                'info' => __('Showing _START_ to _END_ of _TOTAL_ data'), 'infoEmpty' => __('Showing 0 data'), 'filtered' => __('(filtered from _MAX_)'),
                'previous' => __('Previous page'), 'next' => __('Next page'),
            ],
            'pills' => [
                'pending' => __('Pending'), 'review' => __('Under Review'), 'completed' => __('Completed'), 'rejected' => __('Rejected'),
                'cancelled' => __('Cancelled'), 'draft' => __('Draft'),
            ],
            'stages' => ['process_upload' => __('Process Upload'), 'uploading' => __('Uploading')],
        ];
    @endphp
    <script type="application/json" id="pb-config">@json($config)</script>
    <script>
        function deletePublishing(url) {
            $('#delete-publishing-form').attr('action', url);
            $('#confirm-delete-publishing-modal').modal('show');
        }

        $(function () {
            var config = JSON.parse(document.getElementById('pb-config').textContent), text = config.text;
            var locale = document.documentElement.lang === 'id' ? 'id-ID' : 'default';
            $.fn.dataTable.ext.errMode = 'none';

            // Titles and names are typed by users: everything goes into the page as text.
            function escape(value) {
                return String(value ?? '').replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
            }
            function plain(data) { return data ? escape(data) : '-'; }
            function date(data, type) {
                if (type !== 'display') return data;
                return data ? escape(new Date(data).toLocaleDateString(locale, { month: 'long', day: 'numeric', year: 'numeric' })) : '-';
            }
            function name(data, type, row) {
                return '<div class="pb-name"><strong>' + escape(row.title ?? text.untitled) + '</strong><span>' + escape(row.performer ?? '-') + '</span></div>';
            }
            function status(data, type, row) {
                var known = config.pills[row.status] !== undefined;
                var html = '<span class="pb-pill pb-' + (known ? escape(row.status) : 'other') + '">' + escape(config.pills[row.status] ?? row.status) + '</span>';
                if (row.status === 'review' && config.stages[row.review_stage]) html += '<span class="pb-pill pb-stage-' + escape(row.review_stage) + '">' + escape(config.stages[row.review_stage]) + '</span>';
                return '<div class="pb-states">' + html + '</div>';
            }
            function actions(id) {
                var html = '<div class="pb-row-actions"><a href="' + config.view.replace(':id', Number(id)) + '">' + escape(text.view) + '</a>';
                if (config.destroy) html += '<button type="button" class="pb-danger" data-delete="' + escape(config.destroy.replace(':id', Number(id))) + '">' + escape(text.delete) + '</button>';
                return html + '</div>';
            }
            var folder = '<svg viewBox="0 0 160 120" aria-hidden="true"><defs><linearGradient id="pbf" x1="0" x2="1" y1="0" y2="1"><stop offset="0" stop-color="#ffb066"/><stop offset="1" stop-color="#ff7a1a"/></linearGradient></defs>'
                + '<ellipse cx="80" cy="108" rx="62" ry="7" fill="#ff9629" opacity=".14"/><path d="M30 38a6 6 0 0 1 6-6h28l8 9h52a6 6 0 0 1 6 6v8H30z" fill="#ff8a2a" opacity=".55"/>'
                + '<rect x="36" y="28" width="82" height="58" rx="5" fill="#fff" stroke="#ffd2a6"/><path d="M26 52a6 6 0 0 1 6-6h96a6 6 0 0 1 6 6l-6 44a8 8 0 0 1-8 7H40a8 8 0 0 1-8-7z" fill="url(#pbf)"/>'
                + '<path d="M86 60v22.5a6 6 0 1 1-3-5.2V63l16-4v17.5a6 6 0 1 1-3-5.2V57z" fill="#fff"/><path d="M128 22l3 6 6 3-6 3-3 6-3-6-6-3 6-3zM22 30l2 4 4 2-4 2-2 4-2-4-4-2 4-2z" fill="#ff9629" opacity=".8"/></svg>';
            function empty(title, hint) { return '<div class="pb-empty">' + folder + '<strong>' + escape(title) + '</strong><span>' + escape(hint) + '</span></div>'; }

            var built = {};
            function build(key) {
                if (built[key]) return built[key];
                var pane = $('#pb-pane-' + key), error = pane.find('.pb-error');
                var table = pane.find('table')
                    .on('preXhr.dt', function () { error.prop('hidden', true); pane.attr('aria-busy', 'true'); })
                    .on('xhr.dt', function (event, settings, json) {
                        pane.attr('aria-busy', 'false');
                        if (!json || json.success === false) { error.prop('hidden', false); return; }
                        $('#pb-tab-' + key + ' .pb-count').text(Number(json.recordsTotal).toLocaleString(locale));
                    })
                    .on('error.dt', function () { pane.attr('aria-busy', 'false'); error.prop('hidden', false); })
                    .DataTable({
                        processing: true, serverSide: true, autoWidth: false, ordering: true,
                        ajax: config.source.replace(':status', key),
                        pageLength: 10, lengthChange: false, searchDelay: 350, pagingType: 'simple',
                        order: [[5, 'desc']],
                        columns: [
                            { data: null, render: name },
                            { data: null, orderable: false, render: status },
                            { data: 'due_date', render: date },
                            { data: 'finished_at', render: date },
                            { data: 'fullname', defaultContent: '-', render: plain },
                            { data: 'created_at', render: date },
                            { data: 'contract_expired_at', render: date },
                            { data: 'id', orderable: false, searchable: false, render: actions },
                        ],
                        dom: '<"pb-tools"f>r<"pb-scroll"t><"pb-foot"ip>',
                        language: {
                            search: text.search, searchPlaceholder: text.placeholder,
                            emptyTable: empty(text.empty, text.emptyHint), zeroRecords: empty(text.none, text.noneHint),
                            info: text.info, infoEmpty: text.infoEmpty, infoFiltered: text.filtered,
                            processing: '<span class="pb-spinner" aria-hidden="true"></span>' + escape(text.loading), loadingRecords: '',
                            paginate: { previous: text.previous, next: text.next },
                        },
                    });
                pane.find('.dataTables_filter input').attr('aria-label', text.placeholder);
                pane.on('click', '[data-delete]', function () { deletePublishing(this.dataset.delete); });
                error.find('button').on('click', function () { table.ajax.reload(); });
                return (built[key] = table);
            }

            function open(key, remember, initial) {
                $('.pb [data-status]').each(function () { this.setAttribute('aria-selected', this.dataset.status === key); });
                $('.pb-pane').each(function () { this.hidden = this.id !== 'pb-pane-' + key; });
                var existing = built[key];
                build(key);
                if (existing && !initial) existing.ajax.reload(null, false);
                if (remember) {
                    var url = new URL(location.href);
                    url.searchParams.set('status', key);
                    history.replaceState(null, '', url);
                }
            }
            // The tab counts need every table's first response, so each one is built up front; the active one is shown.
            @json(array_keys($sections)).forEach(function (key) { build(key); });
            $('.pb').on('click', '[data-status]', function () { open(this.dataset.status, true); });
            open(@json($active), false, true);
        });
    </script>
@endpush
