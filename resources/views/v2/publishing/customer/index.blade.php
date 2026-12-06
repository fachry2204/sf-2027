{{-- v2 listing. Lists every record and links CRUD to the v2 pages; the v1
     listing does the same for the v1 pages. Delete here goes through the v2
     customer route. Rows are rendered client-side from the customer's own
     publishings; the status tabs only filter those rows. --}}
@extends('layouts.app')
@section('title')
    {{ __('Publishing') }}
@endsection

@php
    // Draft sits beside the page actions; `cancelled` also holds expired requests.
    $sections = [
        'all' => [__('All'), 'all_inclusive', []],
        'pending' => [__('Pending'), 'hourglass_empty', ['pending']],
        'review' => [__('Under Review'), 'overview', ['review']],
        'completed' => [__('Completed'), 'check_circle', ['completed']],
        'rejected' => [__('Rejected'), 'cancel_presentation', ['rejected']],
        'cancelled' => [__('Cancelled'), 'block', ['cancelled', 'expired']],
        'draft' => [__('Draft'), 'description', ['draft']],
    ];
    $active = array_key_exists((string) request('status'), $sections) ? request('status') : 'all';
@endphp

@section('content')
<div class="pb">
    <header class="pb-top">
        <div class="pb-intro">
            <h1>{{ __('Publishing') }}</h1>
            <p>{{ __('Manage and track all your publishing requests.') }}</p>
        </div>
        <div class="pb-actions">
            <button type="button" class="pb-outline" role="tab" data-status="draft" aria-selected="{{ $active === 'draft' ? 'true' : 'false' }}">
                <span class="material-icons-outlined" aria-hidden="true">description</span>{{ __('Draft') }}
                <span class="pb-count" aria-label="{{ __('Total') }}">0</span>
            </button>
            <a href="{{ route('v2.publishing.create') }}" class="pb-primary"><span class="material-icons-outlined" aria-hidden="true">add</span>{{ __('Create Publishing Request') }}</a>
        </div>
    </header>

    @include('components.publishing-migration-banner')

    <div class="pb-box pb-tabs" role="tablist" aria-label="{{ __('Publishing status') }}">
        @foreach (\Illuminate\Support\Arr::except($sections, 'draft') as $key => [$name, $icon])
            <button type="button" role="tab" data-status="{{ $key }}" aria-selected="{{ $key === $active ? 'true' : 'false' }}">
                <span class="material-icons-outlined" aria-hidden="true">{{ $icon }}</span><span>{{ $name }}</span><span class="pb-count" aria-label="{{ __('Total') }}">0</span>
            </button>
        @endforeach
    </div>

    <section class="pb-box pb-pane" role="tabpanel">
        <table class="table albums" id="requests-table" style="width: 100%">
            <thead>
                <tr>
                    <th>{{ __('Title') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Created At') }}</th>
                    <th>{{ __('Due Date') }}</th>
                    <th>{{ __('Action') }}</th>
                </tr>
            </thead>
        </table>
    </section>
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
        $rows = $publishings->map(fn ($p) => $p->only(['id', 'title', 'performer', 'status', 'created_at', 'due_date']))->values();
        $config = [
            'view' => route('v2.publishing.show', ':id'),
            'edit' => route('v2.publishing.edit', ':id'),
            'destroy' => route('v2.publishing.destroy', ':id'),
            'groups' => collect($sections)->map(fn ($s) => $s[2])->all(),
            'text' => [
                'untitled' => __('Untitled Track'), 'view' => __('View'), 'edit' => __('Edit'), 'delete' => __('Delete'),
                'search' => __('Search:'), 'placeholder' => __('Title or artist...'),
                'empty' => __('No data yet'), 'emptyHint' => __('There is no publishing in this category.'),
                'none' => __('No matching publishing'), 'noneHint' => __('Try a different search.'),
                'info' => __('Showing _START_ to _END_ of _TOTAL_ data'), 'infoEmpty' => __('Showing 0 data'), 'filtered' => __('(filtered from _MAX_)'),
                'previous' => __('Previous page'), 'next' => __('Next page'),
            ],
            'pills' => [
                'pending' => __('Pending'), 'review' => __('Under Review'), 'completed' => __('Completed'), 'rejected' => __('Rejected'),
                'cancelled' => __('Cancelled'), 'expired' => __('Expired'), 'draft' => __('Draft'),
            ],
        ];
    @endphp
    <script type="application/json" id="pb-config">@json($config)</script>
    <script type="application/json" id="json-publishings">@json($rows)</script>
    <script>
        function deletePublishing(url) {
            $('#delete-publishing-form').attr('action', url);
            $('#confirm-delete-publishing-modal').modal('show');
        }

        $(function () {
            var config = JSON.parse(document.getElementById('pb-config').textContent), text = config.text;
            var rows = JSON.parse(document.getElementById('json-publishings').textContent);
            var locale = document.documentElement.lang === 'id' ? 'id-ID' : 'default';
            var active = @json($active);

            // Titles and names are typed by users: everything goes into the page as text.
            function escape(value) {
                return String(value ?? '').replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
            }
            function date(data, type) {
                if (type !== 'display') return data;
                return data ? escape(new Date(data).toLocaleDateString(locale, { month: 'long', day: 'numeric', year: 'numeric' })) : '-';
            }
            function name(data, type, row) {
                if (type !== 'display') return (row.title ?? '') + ' ' + (row.performer ?? '');
                return '<div class="pb-name"><strong>' + escape(row.title ?? text.untitled) + '</strong><span>' + escape(row.performer ?? '-') + '</span></div>';
            }
            function status(data, type, row) {
                if (type !== 'display') return config.pills[row.status] ?? row.status;
                var known = config.pills[row.status] !== undefined;
                var cls = row.status === 'expired' ? 'cancelled' : (known ? row.status : 'other');
                return '<div class="pb-states"><span class="pb-pill pb-' + escape(cls) + '">' + escape(config.pills[row.status] ?? row.status) + '</span></div>';
            }
            function actions(id, type, row) {
                var draft = row.status === 'draft';
                var url = (draft ? config.edit : config.view).replace(':id', Number(id));
                var html = '<div class="pb-row-actions"><a href="' + url + '">' + escape(draft ? text.edit : text.view) + '</a>';
                if (draft || row.status === 'rejected') html += '<button type="button" class="pb-danger" data-delete="' + escape(config.destroy.replace(':id', Number(id))) + '">' + escape(text.delete) + '</button>';
                return html + '</div>';
            }
            var folder = '<svg viewBox="0 0 160 120" aria-hidden="true"><defs><linearGradient id="pbf" x1="0" x2="1" y1="0" y2="1"><stop offset="0" stop-color="#ffb066"/><stop offset="1" stop-color="#ff7a1a"/></linearGradient></defs>'
                + '<ellipse cx="80" cy="108" rx="62" ry="7" fill="#ff9629" opacity=".14"/><path d="M30 38a6 6 0 0 1 6-6h28l8 9h52a6 6 0 0 1 6 6v8H30z" fill="#ff8a2a" opacity=".55"/>'
                + '<rect x="36" y="28" width="82" height="58" rx="5" fill="#fff" stroke="#ffd2a6"/><path d="M26 52a6 6 0 0 1 6-6h96a6 6 0 0 1 6 6l-6 44a8 8 0 0 1-8 7H40a8 8 0 0 1-8-7z" fill="url(#pbf)"/>'
                + '<path d="M86 60v22.5a6 6 0 1 1-3-5.2V63l16-4v17.5a6 6 0 1 1-3-5.2V57z" fill="#fff"/><path d="M128 22l3 6 6 3-6 3-3 6-3-6-6-3 6-3zM22 30l2 4 4 2-4 2-2 4-2-4-4-2 4-2z" fill="#ff9629" opacity=".8"/></svg>';
            function empty(title, hint) { return '<div class="pb-empty">' + folder + '<strong>' + escape(title) + '</strong><span>' + escape(hint) + '</span></div>'; }

            function inGroup(key, row) { var g = config.groups[key]; return !g.length || g.indexOf(row.status) !== -1; }
            Object.keys(config.groups).forEach(function (key) {
                var n = rows.filter(function (r) { return inGroup(key, r); }).length;
                $('.pb [data-status="' + key + '"] .pb-count').text(n.toLocaleString(locale));
            });

            // Tabs only filter the rows already on the page.
            $.fn.dataTable.ext.search.push(function (settings, data, index) { return inGroup(active, rows[index]); });

            var table = $('#requests-table').DataTable({
                data: rows, autoWidth: false, pageLength: 10, lengthChange: false, pagingType: 'simple',
                order: [[2, 'desc']],
                columns: [
                    { data: 'title', render: name },
                    { data: 'status', render: status },
                    { data: 'created_at', render: date },
                    { data: 'due_date', render: date },
                    { data: 'id', orderable: false, searchable: false, render: actions },
                ],
                dom: '<"pb-tools"f>r<"pb-scroll"t><"pb-foot"ip>',
                // The tab filter leaves zeroRecords showing; with no search typed the tab is simply empty.
                drawCallback: function () {
                    if (this.api().search() === '') $('#requests-table .pb-empty').replaceWith(empty(text.empty, text.emptyHint));
                },
                language: {
                    search: text.search, searchPlaceholder: text.placeholder,
                    emptyTable: empty(text.empty, text.emptyHint), zeroRecords: empty(text.none, text.noneHint),
                    info: text.info, infoEmpty: text.infoEmpty, infoFiltered: '',
                    paginate: { previous: text.previous, next: text.next },
                },
            });
            $('.dataTables_filter input').attr('aria-label', text.placeholder);
            $('.pb').on('click', '[data-delete]', function () { deletePublishing(this.dataset.delete); });

            function open(key, remember) {
                active = key;
                $('.pb [data-status]').each(function () { this.setAttribute('aria-selected', this.dataset.status === key); });
                table.draw();
                if (remember) {
                    var url = new URL(location.href);
                    url.searchParams.set('status', key);
                    history.replaceState(null, '', url);
                }
            }
            $('.pb').on('click', '[data-status]', function () { open(this.dataset.status, true); });
            open(active, false);
        });
    </script>
@endpush
