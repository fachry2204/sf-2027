{{--
    UI language switch. Native names are deliberately untranslated — a reader
    must recognise their own language whatever the page is in. No flags: flags
    are countries, not languages.

    $floating — true on the guest layout (no navbar): pinned top-right.
--}}
@php
    $floating = $floating ?? false;
    $current = app()->getLocale();
    $languages = ['en' => 'English', 'id' => 'Bahasa Indonesia'];
@endphp

<{{ $floating ? 'div' : 'li' }} class="{{ $floating ? 'position-fixed top-0 end-0 p-3' : 'nav-item' }} dropdown" @if ($floating) style="z-index: 1030" @endif>
    <a class="{{ $floating ? 'btn btn-sm btn-outline-secondary' : 'nav-link' }} dropdown-toggle dropdown-toggle-nocaret d-flex align-items-center gap-1"
       data-bs-toggle="dropdown" href="javascript:;" aria-label="{{ __('Language') }}: {{ $languages[$current] ?? $current }}">
        <i class="material-icons-outlined">translate</i>
        <span class="small fw-semibold text-uppercase">{{ $current }}</span>
    </a>
    <ul class="dropdown-menu dropdown-menu-end shadow">
        @foreach ($languages as $code => $name)
            <li>
                <form method="POST" action="{{ route('locale.update') }}">
                    @csrf
                    <input type="hidden" name="locale" value="{{ $code }}">
                    <button type="submit" class="dropdown-item @if ($code === $current) active @endif"
                            @if ($code === $current) aria-current="true" @endif lang="{{ $code }}">
                        {{ $name }}
                    </button>
                </form>
            </li>
        @endforeach
    </ul>
</{{ $floating ? 'div' : 'li' }}>
