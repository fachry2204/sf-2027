@extends('layouts.app')
@section('title')
{{ $profile->full_name }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ $profile->full_name }}</h1>
            <p>{{ $contact->email }}@if ($profile->phone) · {{ $profile->phone }}@endif · {{ $profile->is_company ? __('Company') : __('Individual') }} · {{ __(ucfirst((string) $profile->status)) }}</p>
        </div>
        @can('view-users')<a class="cs-link" href="{{ route('admin.users.show', $contact->id) }}">{{ __('View in CMS') }}</a>@endcan
    </div>
    <div class="cs-filter">
        @foreach ($tags as $t)
            <form method="POST" action="{{ route('crm.contacts.tags.destroy', [$contact, $t->id]) }}">
                @csrf @method('DELETE')
                <button type="submit" class="cs-pill is-art" aria-label="{{ __('Remove tag :t', ['t' => $t->name]) }}">#{{ $t->name }} ×</button>
            </form>
        @endforeach
        <form class="cs-addtag" method="POST" action="{{ route('crm.contacts.tags.store', $contact) }}">
            @csrf
            <input name="name" maxlength="30" required placeholder="{{ __('New tag') }}" aria-label="{{ __('New tag') }}">
            <button type="submit" class="cs-link">{{ __('Add') }}</button>
        </form>
    </div>
    <div class="cs-two">
        <section class="cs-tile">@include('crm._account', ['limit' => 10])</section>
        <section class="cs-tile">
            <h2>{{ __('Tickets') }}</h2>
            @foreach ($tickets as $t)
                <a class="cs-rel" href="{{ route('crm.tickets.edit', $t) }}">
                    <span class="cs-hist"><b>{{ $t->subject }}</b><small>#{{ $t->id }}</small></span>
                    <span class="cs-pill" style="--p:{{ \App\Models\Cs\Ticket::STATUSES[$t->status][1] ?? '#64748b' }}">{{ __(\App\Models\Cs\Ticket::STATUSES[$t->status][0] ?? $t->status) }}</span>
                </a>
            @endforeach
            <a class="cs-link" href="{{ route('crm.tickets.create', ['u' => $contact->id]) }}">{{ __('Create ticket') }}</a>
            <h2>{{ __('Chat history') }}</h2>
            @forelse ($chats as $c)
                <a class="cs-rel" href="{{ route('admin.cs.index', ['c' => $c->id]) }}">
                    <span class="cs-hist"><b>{{ $c->contactLabel() }}</b><small>{{ $c->last_preview }}</small></span>
                    <span class="cs-pill" style="--p:{{ \App\Models\Cs\Conversation::STATUSES[$c->status][1] ?? '#64748b' }}">{{ __(\App\Models\Cs\Conversation::STATUSES[$c->status][0] ?? $c->status) }}</span>
                </a>
            @empty
                <p class="cs-none">{{ __('No chats yet.') }}</p>
            @endforelse
        </section>
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush
