@php
    $platforms = \App\Services\LandingSettings::lines($c['platforms']);
    $words = \App\Services\LandingSettings::lines($c['tape_words']);
@endphp
<div class="tapes">
    <div class="tape back" aria-hidden="true"><div>@for ($i = 0; $i < 4; $i++)@foreach ($words as $word)<span>{{ $word }}</span>@endforeach @endfor</div></div>
    <div class="tape front">
        <ul class="sr" aria-label="{{ __('Platform distribusi') }}">@foreach ($platforms as $p)<li>{{ $p }}</li>@endforeach</ul>
        <div aria-hidden="true">@for ($i = 0; $i < 4; $i++)@foreach ($platforms as $p)<span class="dsp">@if ($logo = \App\Services\LandingSettings::logo($p))<img src="{{ asset($logo) }}" alt="" width="30" height="30">@endif{{ $p }}</span><span>&#10022;</span>@endforeach @endfor</div>
    </div>
</div>
