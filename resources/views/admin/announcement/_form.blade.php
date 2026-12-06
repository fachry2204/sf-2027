{{-- Shared by create and edit. $announcement is null when creating. --}}
@php
    $editing = isset($announcement);
    $action = $editing ? route('admin.announcement.update', $announcement->id) : route('admin.announcement.store');
    $startValue = old('start_date', $editing ? $announcement->start_date->format('Y-m-d') : '');
    $endValue = old('end_date', $editing ? $announcement->end_date->format('Y-m-d') : '');
    $contentValue = old('content', $editing ? json_encode($announcement->content) : '');
@endphp
<div class="cm">
    <header class="cm-form-top">
        <a href="{{ route('admin.announcement.index') }}" class="cm-back"><span class="material-icons-outlined" aria-hidden="true">arrow_back</span>{{ __('Announcements') }}</a>
        <h1>{{ $editing ? __('Edit Announcement') : __('Create Announcement') }}</h1>
        <p>{{ __('Bagikan informasi penting kepada pengguna Soundfresh.') }}</p>
    </header>

    <form action="{{ $action }}" method="POST" id="announcement-form" class="cm-grid">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="cm-block">
            <h2>{{ __('Announcement Details') }}</h2>
            <p>{{ __('It appears on the Overview page of every user between the two dates.') }}</p>
            <div class="mb-3">
                <label for="title" class="form-label">{{ __('Title') }} <span class="text-danger">*</span></label>
                <input type="text" class="form-control @error('title') is-invalid @enderror" id="title" name="title" value="{{ old('title', $editing ? $announcement->title : '') }}" maxlength="255" required>
                @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="row mb-3">
                <div class="col-md-6 mb-3 mb-md-0">
                    <label for="start_date" class="form-label">{{ __('Start Date') }} <span class="text-danger">*</span></label>
                    <input type="date" class="form-control @error('start_date') is-invalid @enderror" id="start_date" name="start_date" value="{{ $startValue }}" required>
                    @error('start_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label for="end_date" class="form-label">{{ __('End Date') }} <span class="text-danger">*</span></label>
                    <input type="date" class="form-control @error('end_date') is-invalid @enderror" id="end_date" name="end_date" value="{{ $endValue }}" required>
                    @error('end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
            <div class="mb-1">
                <label for="quill-editor" class="form-label">{{ __('Content') }} <span class="text-danger">*</span></label>
                <div id="quill-editor"></div>
                <input type="hidden" name="content" id="content" value="{{ $contentValue }}">
                @error('content') <div class="text-danger mt-1">{{ $message }}</div> @enderror
            </div>
        </section>

        <aside class="cm-block">
            <h2>{{ __('Live preview') }}</h2>
            <p>{{ __('Tampilan pengumuman untuk pengguna.') }}</p>
            <div class="cm-preview">
                <div class="cm-preview-head">
                    <span class="material-icons-outlined" aria-hidden="true">campaign</span>
                    <div><h3 id="inline-preview-title">{{ __('Judul pengumuman akan tampil di sini') }}</h3><small id="inline-preview-dates">{{ __('Pilih tanggal aktif') }}</small></div>
                </div>
                <div class="cm-preview-body" id="inline-preview-content"><p>{{ __('Konten pengumuman akan tampil di sini saat Anda mulai menulis.') }}</p></div>
            </div>
            <div class="cm-note"><span class="material-icons-outlined" aria-hidden="true">calendar_month</span><span><strong>{{ __('Periode aktif') }}:</strong> <span id="inline-preview-period">{{ __('Belum ditentukan') }}</span></span></div>
        </aside>

        <div class="cm-actions cm-block--wide">
            <a href="{{ route('admin.announcement.index') }}" class="cm-ghost">{{ __('Cancel') }}</a>
            <button type="submit" class="cm-primary">{{ $editing ? __('Update Announcement') : __('Publish Announcement') }}</button>
        </div>
    </form>
</div>

@push('css')
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link href="{{ URL::asset('css/sf-communication.css') }}?v={{ filemtime(public_path('css/sf-communication.css')) }}" rel="stylesheet" />
@endpush

@push('script')
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
    @php
        $text = [
            'needTitle' => __('Please enter announcement title.'), 'needContent' => __('Please enter announcement content.'),
            'badDates' => __('End date must be equal to or after the start date.'), 'confirmUpdate' => __('Are you sure you want to update this announcement?'),
            'untitled' => __('Judul pengumuman akan tampil di sini'), 'noContent' => __('Konten pengumuman akan tampil di sini saat Anda mulai menulis.'),
            'pickDates' => __('Pilih tanggal aktif'), 'placeholder' => __('Write your announcement content here...'),
        ];
    @endphp
    <script>
        $(function () {
            var text = @json($text), editing = @json($editing);
            var locale = document.documentElement.lang === 'id' ? 'id-ID' : 'default';
            var quill = new Quill('#quill-editor', {
                theme: 'snow', placeholder: text.placeholder,
                modules: { toolbar: [[{ header: [1, 2, 3, false] }], ['bold', 'italic', 'underline', 'strike'], [{ list: 'ordered' }, { list: 'bullet' }], [{ color: [] }, { background: [] }], [{ align: [] }], ['link', 'image'], ['clean']] }
            });

            // Saved or previously typed content is a Delta JSON string.
            try {
                var saved = $('#content').val();
                if (saved) {
                    var delta = JSON.parse(saved);
                    // Stored content is a JSON string inside JSON, so editing can hand it back double-encoded.
                    if (typeof delta === 'string') delta = JSON.parse(delta);
                    quill.setContents(delta);
                }
            } catch (e) { console.error('Error loading content:', e); }

            $('#announcement-form').on('submit', function (e) {
                if (!$('#title').val().trim()) { e.preventDefault(); alert(text.needTitle); return; }
                if (quill.getText().trim().length === 0) { e.preventDefault(); alert(text.needContent); return; }
                $('#content').val(JSON.stringify(quill.getContents()));
                if (new Date($('#end_date').val()) < new Date($('#start_date').val())) { e.preventDefault(); alert(text.badDates); return; }
                if (editing && !confirm(text.confirmUpdate)) e.preventDefault();
            });

            if (!editing) $('#start_date').attr('min', new Date().toISOString().split('T')[0]);
            $('#start_date').on('change', function () { $('#end_date').attr('min', this.value); });
            $('#end_date').attr('min', $('#start_date').val());

            function day(v) { return new Date(v).toLocaleDateString(locale, { year: 'numeric', month: 'short', day: 'numeric' }); }
            function update() {
                var title = $('#title').val().trim(), start = $('#start_date').val(), end = $('#end_date').val();
                $('#inline-preview-title').text(title || text.untitled);
                if (quill.getText().trim().length === 0) $('#inline-preview-content').empty().append($('<p>').text(text.noContent));
                else $('#inline-preview-content').html(quill.root.innerHTML);
                $('#inline-preview-dates, #inline-preview-period').text(start && end ? day(start) + ' – ' + day(end) : text.pickDates);
            }
            $('#title').on('input', update); $('#start_date, #end_date').on('change', update); quill.on('text-change', update);
            update();
        });
    </script>
@endpush
