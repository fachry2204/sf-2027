@extends('admin.landing._shell')
@section('heading', __('Artikel'))
@section('actions')
    <a class="btn" href="{{ route('articles.index') }}" target="_blank" rel="noopener">{{ __('Lihat halaman') }}</a>
    @if ($ready)<form method="POST" action="{{ route('admin.articles.store') }}">@csrf<button class="btn">{{ __('Tulis sendiri') }}</button></form>@endif
@endsection
@section('content')
    @unless ($ready)
        <p class="msg err">{{ __('Tabel artikel belum ada. Jalankan migrasi database terlebih dahulu.') }}</p>
    @else
        <form method="POST" action="{{ route('admin.articles.generate') }}" class="panel" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = @js(__('Membuat...'))">
            @csrf
            <h2>{{ __('Generate artikel') }}</h2>
            <label class="field">{{ __('Topik') }}<input type="text" name="topic" maxlength="150" required value="{{ old('topic') }}" placeholder="{{ __('Contoh: cara merilis lagu di Spotify') }}"></label>
            <label class="field">{{ __('Kata kunci') }}<input type="text" name="keywords" maxlength="200" value="{{ old('keywords') }}" placeholder="{{ __('Kosongkan agar dibuat otomatis') }}"></label>
            @unless ($hasKey)<small class="warn">{{ __('Isi API key Gemini di bawah agar tombol ini bisa dipakai.') }}</small>@endunless
            <div><button class="btn main" @disabled(! $hasKey)>{{ __('Generate') }}</button></div>
            @include('admin.landing._copy-prompt', ['id' => 'ask', 'label' => __('Salin prompt & buka Gemini'), 'empty' => '',
                'prompt' => \App\Services\GeminiService::articlePrompt('__TOPIC__', '__KEYWORDS__')])
            <small>{{ __('Kalau Generate gagal: salin prompt ke Gemini, lalu tekan "Tulis sendiri" di atas dan tempel hasilnya.') }}</small>
            <small>{{ __('Hasilnya draf beserta gambar realistis. Topik, kata kunci, dan judul dikirim ke Google Gemini.') }}</small>
        </form>

        <div class="panel">
            <h2>{{ __('Daftar artikel') }}</h2>
            @forelse ($articles as $article)
                <div class="row-item">
                    <a class="row-link" href="{{ route('admin.articles.edit', $article) }}">
                        <span>{{ $article->title }}</span>
                        <small>{{ $article->published_at ? __('Terbit').' '.$article->published_at->format('d/m/Y') : __('Draf') }}</small>
                    </a>
                    <a class="btn" href="{{ route('admin.articles.edit', $article) }}" aria-label="{{ __('Edit') }} {{ $article->title }}">{{ __('Edit') }}</a>
                    <form method="POST" action="{{ route('admin.articles.destroy', $article) }}" onsubmit="return confirm(@js(__('Hapus artikel ini? Tidak bisa dikembalikan.')))">
                        @csrf @method('DELETE')
                        <button class="btn del" aria-label="{{ __('Hapus') }} {{ $article->title }}">{{ __('Hapus') }}</button>
                    </form>
                </div>
            @empty
                <small>{{ __('Belum ada artikel.') }}</small>
            @endforelse
            @if ($articles->hasPages())
                <div class="actions">
                    @if ($articles->previousPageUrl())<a class="btn" href="{{ $articles->previousPageUrl() }}">{{ __('Sebelumnya') }}</a>@endif
                    @if ($articles->hasMorePages())<a class="btn" href="{{ $articles->nextPageUrl() }}">{{ __('Berikutnya') }}</a>@endif
                </div>
            @endif
        </div>
    @endunless

    <form method="POST" action="{{ route('admin.articles.key') }}" class="panel" autocomplete="off">
        @csrf
        <h2>{{ __('Pengaturan Gemini') }}</h2>
        <label class="field">{{ __('API key') }}<input type="password" name="gemini_key" autocomplete="new-password" placeholder="{{ $hasKey ? __('Tersimpan. Kosongkan bila tidak diganti.') : __('Tempel API key dari Google AI Studio') }}"></label>
        <label class="field">{{ __('Model (kosongkan agar dideteksi otomatis)') }}<input type="text" name="gemini_model" value="{{ old('gemini_model', $model) }}" placeholder="{{ __('Otomatis') }}"></label>
        @if ($hasKey)<label class="switch"><input type="checkbox" name="remove" value="1"><span>{{ __('Hapus API key') }}</span></label>@endif
        <div><button class="btn">{{ __('Simpan pengaturan') }}</button></div>
    </form>
@endsection
