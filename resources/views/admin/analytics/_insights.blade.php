@forelse ($items as $i)
    <div class="an-in {{ $i['level'] === 'good' ? 'is-good' : ($i['level'] === 'warn' ? 'is-warn' : '') }}">
        @if (!empty($i['tag']))<em>{{ $i['tag'] }}</em>@endif
        <strong>{{ $i['title'] }}</strong>
        <p>{{ $i['text'] }}</p>
    </div>
@empty
    <p class="muted">{{ __('No data yet') }}</p>
@endforelse
