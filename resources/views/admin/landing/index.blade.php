{{-- Standalone panel, opened in its own tab: deliberately not the admin layout. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Pengaturan Landing Page') }} | SoundFresh</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/sf-landing-admin.css') }}?v={{ filemtime(public_path('css/sf-landing-admin.css')) }}" rel="stylesheet">
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') === 'light' ? 'light' : 'dark';</script>
</head>
<body>
@php
    $current = collect($sections)->search(fn ($s) => collect($s[1])->keys()->contains(fn ($n) => $errors->has($n)));
    $current = $errors->has('featured') ? 'featured' : ($current ?: 'featured');
@endphp
<form method="POST" action="{{ route('admin.landing.update') }}" autocomplete="off" class="shell">
    @csrf
    <aside>
        <img src="{{ asset('images/logo-putih.webp') }}" alt="SoundFresh" class="logo">
        <p class="who">{{ __('Pengaturan Landing Page') }}</p>
        <nav aria-label="{{ __('Bagian halaman') }}">
            @foreach ($sections as $key => [$title])
                <button type="button" data-tab="{{ $key }}" aria-current="{{ $key === $current ? 'true' : 'false' }}">{{ $title }}</button>
            @endforeach
            <a href="{{ route('admin.articles.index') }}">{{ __('Artikel') }}</a>
        </nav>
        <a class="back" href="{{ route('admin.home') }}">{{ __('Kembali ke Admin') }}</a>
    </aside>

    <main>
        <div class="bar">
            <h1 id="pane-title">{{ $sections[$current][0] }}</h1>
            <div class="actions">
                <a class="btn" href="{{ route('admin.landing.preview') }}" target="_blank" rel="noopener">{{ __('Lihat halaman') }}</a>
                <button class="btn main" type="submit">{{ __('Simpan') }}</button>
            </div>
        </div>

        @if (session('status'))<p class="msg ok" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="msg err" role="alert">{{ $errors->first() }}</p>@endif
        <p class="hint">{{ __('Kolom yang dikosongkan kembali ke teks bawaan. Perubahan tampil setelah disimpan.') }}</p>

        @foreach ($sections as $key => [$title, $fields])
            <section data-pane="{{ $key }}" aria-label="{{ $title }}" @if ($key !== $current) hidden @endif>
                @if ($key === 'featured')
                    <label class="field">{{ __('Rilis yang tampil besar di halaman depan') }}
                        <input type="search" id="featured-q" placeholder="{{ __('Cari judul rilis atau nama artis') }}" autocomplete="off" aria-controls="featured-list">
                        <span class="picked"><span>{{ __('Dipilih:') }} <b id="featured-picked"></b></span><button type="button" id="featured-clear" hidden>{{ __('Hapus pilihan') }}</button></span>
                        <select name="featured" id="featured-list" size="8">
                            <option value="">{{ __('Tidak ada (tampilkan sampul contoh)') }}</option>
                            @foreach ($options as $r)<option value="{{ $r->id }}" @selected((int) old('featured', $featured?->id) === $r->id)>{{ $r->title }} - {{ \App\Services\LandingSettings::artists($r) }}</option>@endforeach
                        </select>
                        <small id="featured-count" role="status" data-none="{{ __('Tidak ada rilis yang cocok.') }}" data-found="{{ __('rilis cocok') }}"></small>
                        <small>{{ __('Hanya rilis Published yang bisa dipilih. Judul, artis, dan cover ikut tampil.') }}</small>
                        @if ($featured && ! ($featured->cover && \Illuminate\Support\Facades\Storage::disk('local')->exists((string) $featured->cover->identifier)))
                            <small class="warn">{{ __('File cover rilis ini tidak ada di server ini, jadi yang tampil warna polos.') }}</small>
                        @endif
                    </label>
                    <p class="hint">{{ __('Kolom di bawah mengatur sampul dan kartu di sekitarnya.') }}</p>
                @endif

                @foreach ($fields as $name => [$fieldLabel, $type, $default])
                    @if ($type === 'toggle')
                        <label class="switch">
                            <input type="hidden" name="{{ $name }}" value="0">
                            <input type="checkbox" role="switch" name="{{ $name }}" value="1" @checked(old($name, $content[$name] ? '1' : '0') === '1')>
                            <span>{{ $fieldLabel }}</span>
                        </label>
                    @else
                        <label class="field">{{ $fieldLabel }}
                            @if ($type === 'textarea' || $type === 'lines')
                                <textarea name="{{ $name }}" rows="{{ $type === 'lines' ? 6 : 3 }}">{{ old($name, $content[$name]) }}</textarea>
                            @else
                                <input type="{{ $type === 'number' ? 'number' : 'text' }}" name="{{ $name }}" value="{{ old($name, $content[$name]) }}" @if ($type === 'number') min="3" max="12" @endif>
                            @endif
                        </label>
                    @endif
                @endforeach
            </section>
        @endforeach
    </main>
</form>
<script>
    (function () {
        // Featured release search: every typed word must appear in the title or artist, in any order.
        const q = document.getElementById('featured-q'), list = document.getElementById('featured-list'), count = document.getElementById('featured-count');
        const all = [...list.options];
        // The long list only appears while searching; the current choice is always named above it.
        const picked = document.getElementById('featured-picked'), clear = document.getElementById('featured-clear');
        function name() {
            picked.textContent = all.find(o => o.value === list.value)?.text ?? '';
            clear.hidden = ! list.value;
        }
        list.addEventListener('input', name);
        clear.addEventListener('click', () => { list.replaceChildren(...all); list.value = ''; q.value = ''; filter(); name(); list.dispatchEvent(new Event('input', { bubbles: true })); });
        function filter() {
            const words = q.value.toLowerCase().split(/\s+/).filter(Boolean), chosen = list.value;
            let found = 0;
            // The chosen release stays listed, so searching never changes what gets saved.
            const shown = all.filter(o => {
                const hit = words.every(w => o.text.toLowerCase().includes(w));
                if (hit && o.value) found++;
                return hit || o.value === chosen;
            });
            list.replaceChildren(...shown);
            list.value = chosen;
            list.hidden = ! words.length;
            count.textContent = words.length ? (found ? found + ' ' + count.dataset.found : count.dataset.none) : '';
        }
        q.addEventListener('input', e => { e.stopPropagation(); filter(); });
        q.addEventListener('keydown', e => { // Enter picks the first match instead of saving the form
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const first = [...list.options].find(o => o.value && q.value.toLowerCase().split(/\s+/).every(w => o.text.toLowerCase().includes(w)));
            if (first) { list.value = first.value; list.dispatchEvent(new Event('input', { bubbles: true })); }
        });
        filter();
        name();
        const tabs = document.querySelectorAll('[data-tab]'), form = document.querySelector('form');
        let dirty = false;
        function show(key) {
            const tab = document.querySelector('[data-tab="' + key + '"]');
            if (!tab) return;
            tabs.forEach(t => t.setAttribute('aria-current', t === tab));
            document.querySelectorAll('[data-pane]').forEach(p => p.hidden = p.dataset.pane !== key);
            document.getElementById('pane-title').textContent = tab.textContent;
            // On phones the sections are a horizontal strip: keep the active one in view.
            tab.parentElement.scrollLeft = tab.offsetLeft - tab.parentElement.offsetLeft - 8;
        }
        tabs.forEach(t => t.addEventListener('click', () => { show(t.dataset.tab); history.replaceState(null, '', '#' + t.dataset.tab); }));
        @if (! $errors->any()) show(location.hash.slice(1)); @endif
        // Keep the open section after saving.
        form.addEventListener('submit', () => { dirty = false; form.action = form.action.split('#')[0] + location.hash; });
        form.addEventListener('input', () => dirty = true);
        window.addEventListener('beforeunload', e => { if (dirty) e.preventDefault(); });
    })();
</script>
</body>
</html>
