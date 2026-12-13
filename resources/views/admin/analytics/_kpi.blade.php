@php
    $show = fn ($v, $unit) => $unit === 'percent' ? str_replace('.', ',', (string) $v).'%' : ($unit === 'rupiah' ? 'Rp ' : '').number_format((float) $v, 0, ',', '.');
    $word = ['good' => __('Reached'), 'warn' => __('Nearly there'), 'bad' => __('Behind')];
@endphp
@if (session('kpi_saved'))<div class="alert alert-success" role="status">{{ __('KPI targets saved.') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<p class="an-lead">{{ __('Set the targets, then follow how far each one is and what to do. Streams and revenue follow the period above; releases, users and publishing requests use the average of the last 3 full months.') }}</p>

@foreach ($svc as $k => $name)
    <div class="an-sec"><div class="an-bar"><div><h2>{{ __('KPI :s', ['s' => $name]) }}</h2></div></div>
        <div class="an-ins an-ins-2">
            @foreach ($kpi[$k] as $r)
                <div class="an-in an-kpi {{ $r['level'] ? 'is-'.$r['level'] : '' }}">
                    <strong>{{ $r['label'] }}</strong>
                    <p>{{ __('Now') }} <b>{{ $show($r['now'], $r['unit']) }}</b> · {{ __('Target') }} <b>{{ $r['target'] === null ? __('not set') : $show($r['target'], $r['unit']) }}</b></p>
                    @if ($r['level'])
                        <div class="an-kpi-bar" role="progressbar" aria-label="{{ $r['label'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $r['done']) }}"><i style="width:{{ min(100, $r['done']) }}%"></i></div>
                        <p><b>{{ $word[$r['level']] }}</b> · {{ $r['done'] }}%@if ($r['gap'] > 0) · {{ $r['lower'] ? __('over by :n', ['n' => $show($r['gap'], $r['unit'])]) : __(':n short', ['n' => $show($r['gap'], $r['unit'])]) }}@endif</p>
                        @if ($r['steps'])<ul>@foreach ($r['steps'] as $step)<li>{{ $step }}</li>@endforeach</ul>@endif
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endforeach

@can('manage-settings')
    <form class="an-sec" method="POST" action="{{ route('admin.analytics.kpi') }}">
        @csrf
        <div class="an-bar"><div><h2>{{ __('Set KPI targets') }}</h2><small>{{ __('Leave empty for no target. The suggestion is the current figure plus 10%.') }}</small></div></div>
        @foreach ($svc as $k => $name)
            <fieldset class="an-kpi-set"><legend>{{ __('KPI :s', ['s' => $name]) }}</legend>
                @foreach ($kpi[$k] as $r)
                    <label><span>{{ $r['label'] }}{{ $r['unit'] === 'percent' ? ' (%)' : ($r['unit'] === 'rupiah' ? ' (Rp)' : '') }}</span>
                        <input type="number" name="{{ $r['key'] }}" min="0" step="1" @if ($r['unit'] === 'percent') max="100" @endif inputmode="numeric" value="{{ old($r['key'], $r['target']) }}" class="form-control">
                        <small class="muted">{{ __('Suggested: :v', ['v' => $show($r['suggested'], $r['unit'])]) }}</small>
                    </label>
                @endforeach
            </fieldset>
        @endforeach
        <button type="submit" class="an-apply">{{ __('Save targets') }}</button>
    </form>
@endcan
