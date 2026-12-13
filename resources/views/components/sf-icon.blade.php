@props(['name', 'size' => 24])
{{-- SoundFresh's own multicolour icons: public/images/sf-icons --}}
<img src="{{ asset('images/sf-icons/'.$name.'.svg') }}" width="{{ $size }}" height="{{ $size }}" alt="" aria-hidden="true" {{ $attributes->class('sf-icon') }}>
