@extends('admin.landing._shell')
@section('heading', __('Edit artikel'))
@section('actions')
    <a class="btn" href="{{ route('articles.show', $article->slug) }}" target="_blank" rel="noopener">{{ __('Pratinjau') }}</a>
@endsection
@section('content')
    <form method="POST" action="{{ route('admin.articles.update', $article) }}" class="panel" enctype="multipart/form-data">
        @csrf
        <img class="thumb" src="{{ $article->imageUrl() }}" alt="{{ __('Gambar artikel saat ini') }}" width="1200" height="630">
        <div><button class="btn" form="ai-image" @disabled(! app(\App\Services\GeminiService::class)->key())>{{ __('Buat gambar realistis dengan Gemini') }}</button></div>
        <small>{{ __('Gambar dibuat dari judul yang sudah disimpan dan menggantikan gambar unggahan. Simpan perubahan lain lebih dulu.') }}</small>
        <label class="field">{{ __('Unggah gambar (JPG, PNG, atau WEBP, maksimal 4 MB)') }}<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
        @if (is_file($article->uploadPath()))
            <label class="switch"><input type="checkbox" name="remove_image" value="1"><span>{{ __('Hapus gambar unggahan, pakai gambar otomatis') }}</span></label>
        @else
            <small>{{ __('Belum ada unggahan: gambar otomatis dipilih sesuai judul.') }}</small>
        @endif
        <label class="field">{{ __('Judul') }}<input type="text" name="title" maxlength="150" required value="{{ old('title', $article->title) }}"></label>
        <label class="field">{{ __('Ringkasan untuk Google (kosongkan agar dibuat otomatis)') }}<textarea name="excerpt" rows="3" maxlength="300">{{ old('excerpt', $article->excerpt) }}</textarea></label>
        <label class="field">{{ __('Kata kunci SEO (kosongkan agar dibuat otomatis)') }}<input type="text" name="keywords" maxlength="300" value="{{ old('keywords', $article->savedKeywords()) }}" placeholder="{{ $article->suggestedKeywords() }}"></label>
        <label class="field">{{ __('Isi artikel') }}<textarea name="body" rows="20" required>{{ old('body', $article->body) }}</textarea></label>
        <small>{{ __('Format: ## untuk subjudul, - untuk daftar, **tebal**. Kode HTML tidak dijalankan.') }}</small>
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
