@php $badge = ['good' => __('Good'), 'warn' => __('Needs attention'), 'info' => __('Info')]; @endphp
@forelse ($items as $i)
    <div class="an-in {{ $i['level'] === 'good' ? 'is-good' : ($i['level'] === 'warn' ? 'is-warn' : '') }}">
        <div class="an-in-top"><span class="an-flag">{{ $badge[$i['level']] ?? $badge['info'] }}</span>@if (!empty($i['tag']))<em>{{ $i['tag'] }}</em>@endif</div>
        <strong>{{ $i['title'] }}</strong>
        <p>{{ $i['text'] }}</p>
        @if (!empty($i['evidence']))<small class="muted">{{ $i['evidence'] }}</small>@endif
    </div>
@empty
    <p class="muted">{{ __('No data yet') }}</p>
@endforelse
