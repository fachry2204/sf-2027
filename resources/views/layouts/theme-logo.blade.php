@once
<style>
img.theme-logo.theme-logo-dark{display:none}
html[data-bs-theme=dark] img.theme-logo.theme-logo-light{display:none}
html[data-bs-theme=dark] img.theme-logo.theme-logo-dark{display:block}
</style>
@endonce
@php($sizeAttrs = isset($width) ? ' width="'.$width.'" height="'.$height.'"' : '')
<img src="{{ app_logo('light') }}" alt="{{ app_name() }}" class="theme-logo theme-logo-light {{ $class ?? '' }}"{!! $sizeAttrs !!}>
<img src="{{ app_logo('dark') }}" alt="{{ app_name() }}" class="theme-logo theme-logo-dark {{ $class ?? '' }}"{!! $sizeAttrs !!}>
