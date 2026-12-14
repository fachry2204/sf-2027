@extends('layouts.app')
@section('title')
{{ $ticket->exists ? '#'.$ticket->id : __('New ticket') }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ $ticket->exists ? __('Ticket #:n', ['n' => $ticket->id]) : __('New ticket') }}</h1>
            <p>{{ $ticket->user?->name ?? __('Not linked to an artist') }}</p>
        </div>
        @if ($ticket->conversation_id)<a class="cs-link" href="{{ route('admin.cs.index', ['c' => $ticket->conversation_id]) }}">{{ __('Open chat') }}</a>@endif
    </div>
    @if ($errors->any())<p class="cs-msg err" role="alert">{{ $errors->first() }}</p>@endif
    <section class="cs-tile">
        <form class="cs-tpl" method="POST" action="{{ $ticket->exists ? route('crm.tickets.update', $ticket) : route('crm.tickets.store') }}">
            @csrf
            @if ($ticket->exists)
                @method('PUT')
            @else
                <input type="hidden" name="conversation_id" value="{{ $ticket->conversation_id }}"><input type="hidden" name="user_id" value="{{ $ticket->user_id }}">
            @endif
            <label>{{ __('Title') }}<input name="subject" value="{{ old('subject', $ticket->subject) }}" maxlength="150" required></label>
            <label>{{ __('Details') }}<textarea name="description" rows="4" maxlength="4000">{{ old('description', $ticket->description) }}</textarea></label>
            <div class="cs-two">
                <label>{{ __('Category') }}<select name="category"><option value="">{{ __('Not set') }}</option>@foreach (\App\Models\Cs\Conversation::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected(old('category', $ticket->category) === $key)>{{ __($label) }}</option>@endforeach</select></label>
                <label>{{ __('Priority') }}<select name="priority">@foreach (['normal' => __('Normal'), 'high' => __('High')] as $key => $label)<option value="{{ $key }}" @selected(old('priority', $ticket->priority) === $key)>{{ $label }}</option>@endforeach</select></label>
                <label>Status<select name="status">@foreach (\App\Models\Cs\Ticket::STATUSES as $key => [$label])<option value="{{ $key }}" @selected(old('status', $ticket->status) === $key)>{{ __($label) }}</option>@endforeach</select></label>
                <label>{{ __('Assigned to') }}<select name="assigned_to"><option value="">{{ __('Nobody') }}</option>@foreach ($agents as $id => $name)<option value="{{ $id }}" @selected((int) old('assigned_to', $ticket->assigned_to) === $id)>{{ $name }}</option>@endforeach</select></label>
                <label>{{ __('Due date') }}<input type="date" name="due_on" value="{{ old('due_on', $ticket->due_on?->toDateString()) }}"></label>
            </div>
            <button type="submit" class="cs-link">{{ __('Save') }}</button>
        </form>
    </section>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush
