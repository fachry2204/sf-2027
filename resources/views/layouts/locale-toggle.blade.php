{{--
    UI language switch. Native names are deliberately untranslated — a reader
    must recognise their own language whatever the page is in. Each also gets a
    glossy flag (owner's choice); the name and code stay next to it.

    $floating — true on the guest layout (no navbar): pinned top-right.
--}}
@php
    $floating = $floating ?? false;
    $current = app()->getLocale();
    $languages = ['en' => 'English', 'id' => 'Bahasa Indonesia'];
    $flags = [
        'id' => '<path fill="#e70011" d="M0 0h30v10H0z"/><path fill="#fff" d="M0 10h30v10H0z"/>',
        'en' => '<path fill="#012169" d="M0 0h30v20H0z"/><path stroke="#fff" stroke-width="4" d="M0 0l30 20M30 0L0 20"/><path stroke="#c8102e" stroke-width="1.6" d="M0 0l30 20M30 0L0 20"/><path stroke="#fff" stroke-width="6.6" d="M15 0v20M0 10h30"/><path stroke="#c8102e" stroke-width="4" d="M15 0v20M0 10h30"/>',
    ];
    $flag = fn ($code) => '<span class="sf-flag" aria-hidden="true"><svg viewBox="0 0 30 20" preserveAspectRatio="none" focusable="false">'.($flags[$code] ?? '').'</svg></span>';
@endphp

@once
<style>
/* A raised, glossy flag: thickness below, light across the top half. */
.sf-flag { position:relative; display:inline-block; flex:0 0 auto; width:27px; height:19px; overflow:hidden; border-radius:5px; box-shadow:0 2px 0 rgba(0,0,0,.28), 0 4px 8px rgba(0,0,0,.3); }
.sf-flag svg { display:block; width:100%; height:100%; }
.sf-flag::after { content:''; position:absolute; inset:0; border-radius:inherit; background:linear-gradient(180deg,rgba(255,255,255,.6) 0%,rgba(255,255,255,.22) 46%,rgba(255,255,255,0) 52%,rgba(0,0,0,.18) 100%); box-shadow:inset 0 1px 1px rgba(255,255,255,.75), inset 0 0 0 1px rgba(15,23,42,.14); }
</style>
@endonce

<{{ $floating ? 'div' : 'li' }} class="{{ $floating ? 'position-fixed top-0 end-0 p-3' : 'nav-item' }} dropdown" @if ($floating) style="z-index: 1030" @endif>
    <a class="{{ $floating ? 'btn btn-sm btn-outline-secondary' : 'nav-link' }} dropdown-toggle dropdown-toggle-nocaret d-flex align-items-center gap-1"
       data-bs-toggle="dropdown" href="javascript:;" aria-label="{{ __('Language') }}: {{ $languages[$current] ?? $current }}">
        {!! $flag($current) !!}
        <span class="small fw-semibold text-uppercase">{{ $current }}</span>
    </a>
    <ul class="dropdown-menu dropdown-menu-end shadow">
        @foreach ($languages as $code => $name)
            <li>
                <form method="POST" action="{{ route('locale.update') }}">
                    @csrf
                    <input type="hidden" name="locale" value="{{ $code }}">
                    <button type="submit" class="dropdown-item d-flex align-items-center @if ($code === $current) active @endif"
                            @if ($code === $current) aria-current="true" @endif lang="{{ $code }}">
                        {!! $flag($code) !!}<span class="ms-2">{{ $name }}</span>
                    </button>
                </form>
            </li>
        @endforeach
    </ul>
</{{ $floating ? 'div' : 'li' }}>
