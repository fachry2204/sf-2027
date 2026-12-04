@props(['name', 'size' => 24])
{{-- SoundFresh's own multicolour icons: public/icons/sf --}}
<img src="{{ asset('icons/sf/'.$name.'.svg') }}" width="{{ $size }}" height="{{ $size }}" alt="" aria-hidden="true" {{ $attributes->class('sf-icon') }}>
