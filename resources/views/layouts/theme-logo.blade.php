@once
<style>
img.theme-logo.theme-logo-dark{display:none}
html[data-bs-theme=dark] img.theme-logo.theme-logo-light{display:none}
html[data-bs-theme=dark] img.theme-logo.theme-logo-dark{display:block}
</style>
@endonce
@php($fallbackLight = $light ?? 'build/images/logo-soundfresh-full-white.webp')
@php($fallbackDark = $dark ?? 'build/images/logo-soundfresh-full-white.webp')
@php($sizeAttrs = isset($width) ? ' width="'.$width.'" height="'.$height.'"' : '')
<img src="{{ app_logo($fallbackLight, 'light') }}" alt="{{ app_name() }}" class="theme-logo theme-logo-light {{ $class ?? '' }}"{!! $sizeAttrs !!}>
<img src="{{ app_logo($fallbackDark, 'dark') }}" alt="{{ app_name() }}" class="theme-logo theme-logo-dark {{ $class ?? '' }}"{!! $sizeAttrs !!}>
