{{-- v2 listing. Lists every record and links CRUD to the v2 pages; the v1
     listing does the same for the v1 pages. Delete, the DataTables source and
     the exports stay on their shared routes: they are generation-agnostic. --}}
@extends('layouts.app')
@section('title')
    {{ __('All Releases') }}
@endsection

@php
    // This page reads in Indonesian until the visitor picks a language.
    if (!request()->hasCookie(\App\Http\Middleware\SetLocale::COOKIE)) {
        app()->setLocale('id');
    }
    // In the order the team works through them. Draft has its own button beside the exports.
    $sections = [
        'pending' => ['Pending', 'hourglass_empty'],
        'review' => ['Under Review', 'fact_check'],
        'uploading' => ['Uploading', 'cloud_upload'],
        'released' => ['Published', 'published_with_changes'],
        'revision' => ['Revision', 'redo'],
        'rejected' => ['Rejected', 'cancel_presentation'],
        'all' => ['All Releases', 'all_inclusive'],
        'draft' => ['Draft', 'description'],
    ];
    $canViewAll = auth()->user()->can('view-releases-all');
    // Limited viewers (e.g. Partner) only see published releases.
    if (!$canViewAll) {
        $sections = ['released' => $sections['released']];
    }
    $active = array_key_exists((string) request('status'), $sections) ? request('status')
        : (request()->filled('q') && isset($sections['all']) ? 'all' : array_key_first($sections));
    $number = fn ($value) => number_format($value, 0, ',', '.');
@endphp

@section('content')
<div class="rl">
    <header class="rl-hero">
        <div class="rl-intro">
            <nav aria-label="breadcrumb"><ol class="rl-crumbs"><li>{{ __('Workspace') }}</li><li>Aggregator</li><li aria-current="page">{{ __('All Releases') }}</li></ol></nav>
            <h1>{{ __('All Releases') }}</h1>
            <p>{{ __('Manage every Soundfresh music release easily, in one place.') }}</p>
        </div>
        <div class="rl-wave" aria-hidden="true">
            @foreach ([3,6,4,9,14,8,20,12,26,16,34,22,40,28,18,32,14,24,10,18,8,12,5,8,3] as $bar)<i style="height:{{ $bar }}px"></i>@endforeach
        </div>
        <div class="rl-actions">
            @if (isset($sections['draft']))
                <button type="button" class="rl-draft-tab" role="tab" id="rl-tab-draft" data-status="draft" aria-controls="rl-panel-draft" aria-selected="{{ $active === 'draft' ? 'true' : 'false' }}">
                    <span class="material-icons-outlined" aria-hidden="true">description</span><span>{{ __('Draft (') }}<span class="count">{{ $number($by_status['draft'] ?? 0) }}</span>)</span>
                </button>
            @endif
            <form action="{{ route('admin.releases.export.releases') }}" method="POST">
                @csrf
                <button type="submit" class="rl-outline"><span class="material-icons-outlined" aria-hidden="true">download</span>{{ __('Export Releases') }}</button>
            </form>
            <form action="{{ route('admin.releases.export.tracks') }}" method="POST">
                @csrf
                <button type="submit" class="rl-outline"><span class="material-icons-outlined" aria-hidden="true">download</span>{{ __('Export Tracks') }}</button>
            </form>
            @can('create-releases')
                <a href="{{ route('v2.admin.release.create') }}" class="rl-primary"><span class="material-icons-outlined" aria-hidden="true">person_add</span>{{ __('Create Release for User') }}</a>
            @endcan
        </div>
    </header>

    <section class="rl-stats" aria-label="{{ __('Release summary') }}">
        @foreach ([['album', __('Albums Released'), $by_type['album'] ?? 0], ['library_music', __('Singles Released'), $by_type['single'] ?? 0], ['music_note', __('Total Tracks'), $by_type['tracks'] ?? 0]] as [$icon, $label, $value])
            <article class="rl-box rl-stat">
                <span class="rl-icon material-icons-outlined" aria-hidden="true">{{ $icon }}</span>
                <div><strong>{{ $number($value) }}</strong><span>{{ $label }}</span></div>
            </article>
        @endforeach
    </section>

    <div class="rl-filters" role="tablist" aria-label="{{ __('Release Status') }}">
        @foreach (\Illuminate\Support\Arr::except($sections, 'draft') as $key => [$name, $icon])
            <button type="button" role="tab" id="rl-tab-{{ $key }}" data-status="{{ $key }}" aria-controls="rl-panel-{{ $key }}" aria-selected="{{ $key === $active ? 'true' : 'false' }}">
                <span class="material-icons-outlined" aria-hidden="true">{{ $icon }}</span><span>{{ __($name) }} (<span class="count">{{ $number($by_status[$key] ?? 0) }}</span>)</span>
            </button>
        @endforeach
    </div>

    @foreach ($sections as $key => $section)
        <section class="rl-box rl-panel" role="tabpanel" id="rl-panel-{{ $key }}" aria-labelledby="rl-tab-{{ $key }}" @if($key !== $active) hidden @endif>
            <div class="rl-error" role="alert" hidden>
                <span class="material-icons-outlined" aria-hidden="true">error_outline</span>
                <p>{{ __('The release data could not be loaded.') }}</p>
                <button type="button" class="rl-outline">{{ __('Try again') }}</button>
            </div>
            <table class="table albums" id="{{ $key }}" style="width:100%">
                <thead>
                    <tr>
                        <th>{{ __('Album') }}</th>
                        <th>{{ __('Number of Tracks') }}</th>
                        <th>{{ __('Release Status') }}</th>
                        <th>{{ __('Release Date') }}</th>
                        <th>{{ __('Uploaded By') }}</th>
                        <th>{{ __('Aggregator') }}</th>
                        <th>{{ __('Uploaded At') }}</th>
                        @if (in_array($key, ['released', 'all']))
                            <th>{{ __('Verified At') }}</th>
                            <th>{{ __('Contract Expiry Date') }}</th>
                        @endif
                        <th>{{ __('Action') }}</th>
                    </tr>
                </thead>
            </table>
        </section>
    @endforeach
</div>
@endsection

@push('css')
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ URL::asset('build/plugins/datatable/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/sf-releases.css') }}?v={{ filemtime(public_path('css/sf-releases.css')) }}" rel="stylesheet">
    <style>.rl-hero::after { background-image:url('{{ asset('images/soundfresh-account-pending-bg.webp') }}'); }</style>
@endpush

@push('script')
    <script src="{{ URL::asset('build/plugins/datatable/js/jquery.dataTables.min.js') }}"></script>
    <script src="{{ URL::asset('build/plugins/datatable/js/dataTables.bootstrap5.min.js') }}"></script>
    @php
        $config = [
            'source' => route('admin.releases.get_data', ':status'),
            'view' => $canViewAll ? route('v2.admin.release.show', ':id') : null,
            'edit' => auth()->user()->can('edit-releases') ? route('v2.admin.release.edit', ':id') : null,
            'placeholder' => '/build/images/album-placeholder.webp',
            'text' => [
                'untitled' => __('Untitled Album'), 'view' => __('View'), 'edit' => __('Edit'), 'more' => __('More actions'),
                'search' => __('Search releases...'), 'show' => __('Show'), 'entries' => __('entries'),
                'empty' => __('No releases here yet.'), 'none' => __('No matching releases'), 'loading' => __('Loading data...'),
                'info' => __('Showing _START_ to _END_ of _TOTAL_ releases'), 'infoEmpty' => __('Showing 0 releases'), 'filtered' => __('(filtered from _MAX_)'),
                'previous' => __('Previous'), 'next' => __('Next'),
            ],
            'badges' => array_map(fn ($status) => __($status[0]), config('release-status')),
        ];
    @endphp
    <script type="application/json" id="rl-config">@json($config)</script>
    <script>
        $(function () {
            var config = JSON.parse(document.getElementById('rl-config').textContent), text = config.text;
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
            function album(data, type, row) {
                var first = row.primaryartists && row.primaryartists[0];
                var artist = first ? (first.name ?? first) : '-';
                return '<div class="rl-album"><img src="' + escape(row.thumbnail_url || config.placeholder) + '" width="48" height="48" alt="" loading="lazy">'
                    + '<div><strong>' + escape(row.title ?? text.untitled) + '</strong><span>' + escape(artist) + '</span></div></div>';
            }
            function badge(data, type, row) {
                return '<span class="rl-pill rl-' + escape(row.status) + '">' + escape(config.badges[row.status] ?? row.status) + '</span>';
            }
            function actions(id) {
                var html = '<div class="rl-row-actions">';
                if (config.view) html += '<a href="' + config.view.replace(':id', Number(id)) + '" title="' + escape(text.view) + '" aria-label="' + escape(text.view) + '"><span class="material-icons-outlined" aria-hidden="true">visibility</span></a>';
                if (config.edit) html += '<div class="dropdown"><button type="button" data-bs-toggle="dropdown" data-bs-popper-config=\'{"strategy":"fixed"}\' aria-expanded="false" title="' + escape(text.more) + '" aria-label="' + escape(text.more) + '"><span class="material-icons-outlined" aria-hidden="true">more_horiz</span></button>'
                    + '<div class="dropdown-menu dropdown-menu-end"><a class="dropdown-item" href="' + config.edit.replace(':id', Number(id)) + '">' + escape(text.edit) + '</a></div></div>';
                return html + '</div>';
            }
            function columns(status) {
                var list = [
                    { data: null, render: album },
                    { data: 'tracknum', render: plain },
                    { data: null, render: badge },
                    { data: 'releaseon', render: date },
                    { data: 'fullname', defaultContent: '-', render: plain },
                    { data: 'aggregator', defaultContent: '-', render: plain },
                    { data: 'created_at', render: date },
                ];
                if (status === 'released' || status === 'all') list.push({ data: 'verified_at', render: date }, { data: 'contract_expired_at', render: date });
                list.push({ data: 'id', orderable: false, searchable: false, render: actions });
                return list;
            }

            // A table is built the first time its tab is opened.
            var built = {};
            function build(status) {
                if (built[status]) return built[status];
                var panel = $('#rl-panel-' + status), error = panel.find('.rl-error');
                var table = panel.find('table')
                    .on('preXhr.dt', function () { error.prop('hidden', true); panel.attr('aria-busy', 'true'); })
                    .on('xhr.dt', function (event, settings, json) { panel.attr('aria-busy', 'false'); if (!json || json.success === false) error.prop('hidden', false); })
                    .on('error.dt', function () { panel.attr('aria-busy', 'false'); error.prop('hidden', false); })
                    .DataTable({
                        processing: true, serverSide: true, autoWidth: false,
                        ajax: config.source.replace(':status', status),
                        search: { search: new URLSearchParams(location.search).get('q') || '' },
                        pageLength: 10, lengthChange: true, searchDelay: 350,
                        order: [6, 'desc'],
                        columns: columns(status),
                        dom: '<"rl-tools"lf>r<"rl-scroll"t><"rl-foot"ip>',
                        language: {
                            lengthMenu: text.show + ' _MENU_ ' + text.entries, search: '', searchPlaceholder: text.search,
                            emptyTable: text.empty, zeroRecords: text.none, info: text.info, infoEmpty: text.infoEmpty, infoFiltered: text.filtered,
                            processing: '<span class="rl-spinner" aria-hidden="true"></span>' + escape(text.loading), loadingRecords: '',
                            paginate: { previous: text.previous, next: text.next },
                        },
                    });
                panel.find('.dataTables_filter input').attr('aria-label', text.search);
                error.find('button').on('click', function () { table.ajax.reload(); });
                return (built[status] = table);
            }
            // A missing cover falls back to the placeholder.
            document.querySelector('.rl').addEventListener('error', function (event) {
                var image = event.target;
                if (image.tagName === 'IMG' && !image.src.endsWith(config.placeholder)) image.src = config.placeholder;
            }, true);

            function open(status, remember) {
                $('.rl [data-status]').each(function () { this.setAttribute('aria-selected', this.dataset.status === status); });
                $('.rl-panel').each(function () { this.hidden = this.id !== 'rl-panel-' + status; });
                var existing = built[status];
                build(status);
                if (existing) existing.ajax.reload(null, false);
                if (remember) {
                    var url = new URL(location.href);
                    url.searchParams.set('status', status);
                    history.replaceState(null, '', url);
                }
            }
            // The sidebar highlights by exact address, which misses once ?status= or ?q= is in it.
            $('#sidenav a[href="' + location.origin + location.pathname + '"]').parents('li').addClass('mm-active').parent('ul').addClass('mm-show');
            $('.rl').on('click', '[data-status]', function () { open(this.dataset.status, true); });
            open(@json($active), false);
        });
    </script>
@endpush
