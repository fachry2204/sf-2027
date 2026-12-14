@extends('layouts.app')
@section('title')
{{ __('Tickets') }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ __('Tickets') }}</h1>
            <p>{{ __('Problems that take longer than one reply.') }}</p>
        </div>
        <a class="cs-link" href="{{ route('crm.tickets.create') }}">{{ __('New ticket') }}</a>
    </div>
    @if (session('status'))<p class="cs-msg ok" role="status">{{ session('status') }}</p>@endif
    <nav class="cs-tabs cs-filter" aria-label="{{ __('Filter') }}">
        @foreach (['open' => __('Open chats'), 'overdue' => __('Overdue'), 'mine' => __('Assigned to me'), 'done' => __('Resolved')] as $key => $label)
            <a href="{{ route('crm.tickets.index', ['f' => $key]) }}" class="{{ $filter === $key ? 'is-on' : '' }}">{{ $label }}</a>
        @endforeach
    </nav>
    <section class="cs-tile cs-scroll">
        <table class="cs-tbl">
            <thead><tr><th>No.</th><th>{{ __('Title') }}</th><th>{{ __('Name') }}</th><th>{{ __('Priority') }}</th><th>{{ __('Due date') }}</th><th>{{ __('Assigned to') }}</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($tickets as $t)
                    <tr>
                        <td>#{{ $t->id }}</td>
                        <td><a href="{{ route('crm.tickets.edit', $t) }}"><b>{{ $t->subject }}</b></a></td>
                        <td>{{ $t->user?->name ?? '-' }}</td>
                        <td>@if ($t->priority === 'high')<span class="cs-pill is-hi">{{ __('High') }}</span>@else{{ __('Normal') }}@endif</td>
                        <td>{{ $t->due_on?->translatedFormat('j M Y') ?? '-' }}</td>
                        <td>{{ $t->assignee?->name ?? __('Nobody') }}</td>
                        <td><span class="cs-pill" style="--p:{{ \App\Models\Cs\Ticket::STATUSES[$t->status][1] ?? '#64748b' }}">{{ __(\App\Models\Cs\Ticket::STATUSES[$t->status][0] ?? $t->status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7">{{ __('No tickets here.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{ $tickets->links('pagination::bootstrap-5') }}
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush
