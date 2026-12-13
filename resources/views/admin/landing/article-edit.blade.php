@extends('admin.landing._shell')
@section('heading', __('Edit artikel'))
@section('actions')
    <a class="btn" href="{{ route('articles.show', $article->slug) }}" target="_blank" rel="noopener">{{ __('Pratinjau') }}</a>
@endsection
@push('head')
    <link rel="stylesheet" href="https://uicdn.toast.com/editor/3.2.2/toastui-editor.min.css">
    <link rel="stylesheet" href="https://uicdn.toast.com/editor/3.2.2/theme/toastui-editor-dark.min.css">
@endpush
@push('scripts')
<script src="https://uicdn.toast.com/editor/3.2.2/toastui-editor-all.min.js"></script>
<script>
    (function () {
        // The article is still saved as Markdown; without the editor (CDN blocked) the plain textarea keeps working.
        const area = document.getElementById('body');
        if (window.toastui) {
            const editor = new toastui.Editor({
                el: document.getElementById('editor'), initialValue: area.value, initialEditType: 'wysiwyg', hideModeSwitch: true,
                height: '560px', usageStatistics: false, autofocus: false,
                theme: document.documentElement.dataset.theme === 'light' ? 'light' : 'dark',
                toolbarItems: [['heading', 'bold', 'italic', 'strike'], ['ul', 'ol', 'quote', 'hr'], ['link', 'table']],
            });
            area.hidden = true;
            area.required = false;
            // Untouched text is left exactly as stored. The editor writes <br> for blank lines, which the site shows as text.
            editor.on('change', () => area.value = editor.getMarkdown().replace(/<br\s*\/?>/gi, ''));
        }

        const file = document.querySelector('.drop input'), status = document.getElementById('drop-status'), thumb = document.querySelector('.thumb');
        file.addEventListener('change', () => {
            const chosen = file.files[0], big = chosen && chosen.size > 4 * 1024 * 1024;
            if (big) file.value = '';
            status.textContent = ! chosen ? '' : big ? status.dataset.big
                : status.dataset.chosen.replace(':file', chosen.name + ' (' + Math.ceil(chosen.size / 1024) + ' KB)');
            if (chosen && ! big) thumb.src = URL.createObjectURL(chosen);
        });
    })();
</script>
@endpush
@section('content')
    <form method="POST" action="{{ route('admin.articles.update', $article) }}" class="panel" enctype="multipart/form-data">
        @csrf
        <img class="thumb" src="{{ $article->imageUrl() }}" alt="{{ __('Gambar artikel saat ini') }}" width="1200" height="630">
        @include('admin.landing._copy-prompt', ['id' => 'pic', 'label' => __('Salin prompt gambar & buka Gemini'), 'empty' => $article->title,
            'prompt' => \App\Services\GeminiService::imagePrompt('__TITLE__')])
        <small>{{ __('Simpan gambar dari Gemini, lalu unggah di kotak di bawah.') }}</small>
        <div><button class="btn" form="ai-image" @disabled(! app(\App\Services\GeminiService::class)->key())>{{ __('Buat gambar realistis dengan Gemini') }}</button></div>
        <small>{{ __('Gambar dibuat dari judul yang sudah disimpan dan menggantikan gambar unggahan. Simpan perubahan lain lebih dulu.') }}</small>
        <label class="drop">
            <input type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-describedby="drop-hint">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5 5 5M5 16v3a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-3"/></svg>
            <b>{{ __('Unggah gambar artikel') }}</b>
            <span>{{ __('Klik untuk memilih, atau seret gambar ke sini') }}</span>
            <small id="drop-hint">{{ __('JPG, PNG, atau WEBP, maksimal 4 MB. Ukuran terbaik 1200 x 630; ukuran lain dipotong di tengah.') }}</small>
            <small id="drop-status" role="status" data-chosen="{{ __('Dipilih: :file. Tekan Simpan untuk mengunggah.') }}" data-big="{{ __('Gambar lebih dari 4 MB. Pilih yang lebih kecil.') }}"></small>
        </label>
        @if (is_file($article->uploadPath()))
            <label class="switch"><input type="checkbox" name="remove_image" value="1"><span>{{ __('Hapus gambar unggahan, pakai gambar otomatis') }}</span></label>
        @else
            <small>{{ __('Belum ada unggahan: gambar otomatis dipilih sesuai judul.') }}</small>
        @endif
        <label class="field">{{ __('Judul') }}<input type="text" name="title" maxlength="150" required value="{{ old('title', $article->title) }}"></label>
        <label class="field">{{ __('Ringkasan untuk Google (kosongkan agar dibuat otomatis)') }}<textarea name="excerpt" rows="3" maxlength="300">{{ old('excerpt', $article->excerpt) }}</textarea></label>
        <label class="field">{{ __('Kata kunci SEO (kosongkan agar dibuat otomatis)') }}<input type="text" name="keywords" maxlength="300" value="{{ old('keywords', $article->savedKeywords()) }}" placeholder="{{ $article->suggestedKeywords() }}"></label>
        <div class="field"><label for="body">{{ __('Isi artikel') }}</label><textarea id="body" name="body" rows="20" required>{{ old('body', $article->body) }}</textarea><div id="editor"></div></div>
        <label class="field">{{ __('Status') }}
            <select name="publish">
                <option value="0" @selected(old('publish', $article->published_at ? '1' : '0') === '0')>{{ __('Draf') }}</option>
                <option value="1" @selected(old('publish', $article->published_at ? '1' : '0') === '1')>{{ __('Terbitkan') }}</option>
            </select>
        </label>
        <div><button class="btn main">{{ __('Simpan') }}</button></div>
    </form>
    <form id="ai-image" method="POST" action="{{ route('admin.articles.image', $article) }}" onsubmit="const b = document.querySelector('[form=ai-image]'); b.disabled = true; b.textContent = @js(__('Membuat...'))">@csrf</form>
    <form method="POST" action="{{ route('admin.articles.destroy', $article) }}" onsubmit="return confirm(@js(__('Hapus artikel ini? Tidak bisa dikembalikan.')))">
        @csrf @method('DELETE')
        <button class="btn danger">{{ __('Hapus artikel') }}</button>
    </form>
@endsection
