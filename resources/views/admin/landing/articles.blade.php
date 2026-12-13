@extends('admin.landing._shell')
@section('heading', __('Artikel'))
@section('actions')
    <a class="btn" href="{{ route('articles.index') }}" target="_blank" rel="noopener">{{ __('Lihat halaman') }}</a>
    @if ($ready)<form method="POST" action="{{ route('admin.articles.store') }}">@csrf<button class="btn">{{ __('Tulis sendiri') }}</button></form>@endif
@endsection
@push('scripts')
<script>
    (function () {
        const button = document.getElementById('find-topics');
        if (! button) return;
        const box = document.getElementById('topics'), note = document.getElementById('topics-note'), list = box.querySelector('ul'), label = button.textContent;
        button.addEventListener('click', async () => {
            button.disabled = true;
            button.textContent = button.dataset.busy;
            list.replaceChildren();
            try {
                const response = await fetch(button.dataset.url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': button.form.querySelector('[name=_token]').value } });
                if (! response.ok) throw new Error(response.status);
                const found = await response.json();
                list.append(...found.topics.map(topic => {
                    const item = document.createElement('li'), pick = document.createElement('button');
                    pick.type = 'button';
                    pick.textContent = topic;
                    pick.addEventListener('click', () => { const field = button.form.querySelector('[name=topic]'); field.value = topic; field.focus(); });
                    item.append(pick);
                    return item;
                }));
                note.textContent = note.dataset[found.source];
            } catch (e) {
                note.textContent = note.dataset.fail;
            }
            box.hidden = false;
            button.disabled = false;
            button.textContent = label;
        });
    })();
</script>
@endpush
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
            <div class="actions">
                <button class="btn main" @disabled(! $hasKey)>{{ __('Generate') }}</button>
                <button type="button" class="btn" id="find-topics" aria-controls="topics" data-url="{{ route('admin.articles.topics') }}" data-busy="{{ __('Mencari...') }}">{{ __('Cari topik') }}</button>
            </div>
            <div id="topics" class="topics" hidden>
                <small id="topics-note" role="status" data-search="{{ __('Topik terkini dari pencarian Google. Klik untuk memakai.') }}" data-model="{{ __('Saran Gemini tanpa pencarian, mungkin bukan yang terbaru. Klik untuk memakai.') }}" data-list="{{ __('Gemini tidak bisa dihubungi: ini daftar umum, bukan tren saat ini. Klik untuk memakai.') }}" data-fail="{{ __('Topik gagal dimuat. Muat ulang halaman lalu coba lagi.') }}"></small>
                <ul></ul>
                @include('admin.landing._copy-prompt', ['id' => 'find', 'label' => __('Cari yang terbaru di Gemini'), 'prompt' => \App\Services\GeminiService::topicsPrompt()])
            </div>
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
