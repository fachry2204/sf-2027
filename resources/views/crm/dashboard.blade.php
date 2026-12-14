@extends('layouts.app')
@section('title')
{{ __('CRM Dashboard') }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ __('CRM Dashboard') }}</h1>
            <p>{{ __('Service for SoundFresh artists and labels.') }}</p>
        </div>
    </div>
    <div class="cs-stats">
        @foreach ([
            ['#FF9629', 'hourglass', __('Waiting for reply'), number_format($waiting, 0, ',', '.')],
            ['#3b82f6', 'clock', __('Average first reply (7 days)'), $firstReply === null ? '-' : __(':n min', ['n' => number_format($firstReply, 0, ',', '.')])],
            ['#22c55e', 'check', __('Resolved today'), number_format($doneToday, 0, ',', '.')],
            ['#ED3024', 'warning', __('Waiting over 1 hour'), number_format($overdue, 0, ',', '.')],
            ['#7C3AED', 'ticket', __('Overdue tickets'), number_format($lateTickets, 0, ',', '.')],
            ['#FFC933', 'star', __('Average rating (30 days)'), $rating === null ? '-' : number_format($rating, 1, ',', '.')],
        ] as [$color, $icon, $label, $value])
            <div class="cs-kpi" style="--k:{{ $color }}"><x-sf-icon :name="$icon" /><div><small>{{ $label }}</small><strong>{{ $value }}</strong></div></div>
        @endforeach
    </div>
    <div class="cs-two">
        <section class="cs-tile">
            <h2>{{ __('Top issues (7 days)') }}</h2>
            @forelse ($categories as $key => $n)
                <div class="cs-meter"><span>{{ __(\App\Models\Cs\Conversation::CATEGORIES[$key] ?? $key) }}</span><i style="width:{{ round($n / $categories->max() * 100) }}%"></i><b>{{ number_format($n, 0, ',', '.') }}</b></div>
            @empty
                <p class="cs-none">{{ __('No categorised chats yet.') }}</p>
            @endforelse
        </section>
        <section class="cs-tile cs-scroll">
            <h2>{{ __('Team load') }}</h2>
            <table class="cs-tbl is-narrow">
                <thead><tr><th>Staff</th><th>{{ __('Open chats') }}</th><th>{{ __('Resolved today') }}</th></tr></thead>
                <tbody>
                    @forelse ($load as $row)
                        <tr><td>{{ $row['name'] }}</td><td>{{ $row['open'] }}</td><td>{{ $row['done'] }}</td></tr>
                    @empty
                        <tr><td colspan="3">{{ __('No conversations yet. Incoming messages appear here.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush
