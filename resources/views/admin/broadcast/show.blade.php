@extends('layouts.app')
@section('title')
Broadcast Details
@endsection
@section('content')
<div class="cm">
    <header class="cm-form-top">
        <a href="{{ route('admin.broadcast.index') }}" class="cm-back"><span class="material-icons-outlined" aria-hidden="true">arrow_back</span>{{ __('Broadcast Messages') }}</a>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1>{{ __('Broadcast Details') }}</h1>
            <div class="d-flex gap-2">
                @can('broadcast')
                    @if($broadcast->status === 'draft')
                        <a href="{{ route('admin.broadcast.edit', $broadcast->id) }}" class="btn btn-outline-primary d-flex align-items-center">
                            <span class="material-icons-outlined me-1">edit</span>
                            {{ __('Edit') }}
                        </a>
                        <form action="{{ route('admin.broadcast.destroy', $broadcast->id) }}" method="POST" style="display: inline;">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger d-flex align-items-center"
                                    onclick="return confirm('Are you sure you want to delete this broadcast?')">
                                <span class="material-icons-outlined me-1">delete</span>
                                {{ __('Delete') }}
                            </button>
                        </form>
                    @endif
                @endcan
            </div>
        </div>
        <p>{{ __('Check the message and recipients before it is sent.') }}</p>
    </header>
    <div class="row">
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header">
                    <h6 class="card-title mb-0 fw-bold">{{ __('Message Content') }}</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">{{ __('Status') }}</label>
                        <div>
                            @if($broadcast->status === 'draft')
                                <span class="badge bg-secondary">{{ __('Draft') }}</span>
                            @elseif($broadcast->status === 'pending')
                                <span class="badge bg-warning">{{ __('Sending...') }}</span>
                                <small class="text-muted ms-2">
                                    Broadcast is being sent in the background
                                    @if($broadcast->total_chunks > 0)
                                        — {{ $broadcast->completed_chunks }} of {{ $broadcast->total_chunks }} chunks completed
                                    @endif
                                </small>
                            @elseif($broadcast->status === 'failed')
                                <span class="badge bg-danger">{{ __('Failed') }}</span>
                                @if($broadcast->total_chunks > 0)
                                    <small class="text-muted ms-2">
                                        {{ $broadcast->completed_chunks }} of {{ $broadcast->total_chunks }} chunks completed.
                                        Please check the logs for details.
                                    </small>
                                @endif
                            @else
                                <span class="badge bg-success">{{ __('Sent') }}</span>
                                @if($broadcast->sent_at)
                                    <small class="text-muted ms-2">Sent on {{ $broadcast->sent_at->format('F d, Y H:i') }}</small>
                                @endif
                            @endif
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">{{ __('Subject') }}</label>
                        <p>{{ $broadcast->subject }}</p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">{{ __('Message') }}</label>
                        <div class="p-3 bg-body-secondary rounded">
                            {!! nl2br(e($broadcast->message)) !!}
                        </div>
                    </div>

                    @if($broadcast->status === 'draft')
                        <div class="mt-4">
                            <form action="{{ route('admin.broadcast.send', $broadcast->id) }}" method="POST"
                                  onsubmit="return confirm('Are you sure you want to send this broadcast to {{ $broadcast->recipient_count }} recipients? This action cannot be undone.');">
                                @csrf
                                <button type="submit" class="btn btn-primary w-100 d-flex align-items-center justify-content-center">
                                    <span class="material-icons-outlined me-1">send</span>
                                    Send Broadcast to {{ $broadcast->recipient_count }} Recipients
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header">
                    <h6 class="card-title mb-0 fw-bold">{{ __('Broadcast Information') }}</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">{{ __('Created By') }}</label>
                        <p>{{ $broadcast->creator->name }}</p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">{{ __('Created Date') }}</label>
                        <p>{{ $broadcast->created_at->format('F d, Y H:i') }}</p>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">{{ __('Last Updated') }}</label>
                        <p>{{ $broadcast->updated_at->format('F d, Y H:i') }}</p>
                    </div>
                    @if($broadcast->show_in_announcement)
                        <div class="mb-3">
                            <label class="form-label fw-bold">{{ __('Show in Announcements') }}</label>
                            <p>{{ $broadcast->announcement_start?->format('d M Y') }} – {{ $broadcast->announcement_end?->format('d M Y') }}</p>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h6 class="card-title mb-0 fw-bold">{{ __('Recipients') }}</h6>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-muted">{{ __('Selection Mode:') }}</span>
                        <strong>
                            @if($broadcast->selection_mode === 'include')
                                <span class="badge bg-success">{{ __('Include Mode') }}</span>
                            @else
                                <span class="badge bg-info">{{ __('Exclude Mode') }}</span>
                            @endif
                        </strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-muted">{{ __('Total Users:') }}</span>
                        <strong>{{ $totalUsers }}</strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="text-muted">
                            @if($broadcast->selection_mode === 'include')
                                Selected:
                            @else
                                Excluded:
                            @endif
                        </span>
                        <strong>{{ $excludedCount }}</strong>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold">{{ __('Recipients:') }}</span>
                        <strong class="text-primary fs-5">{{ $broadcast->recipient_count }}</strong>
                    </div>

                    @if($excludedCount > 0)
                        <div class="mt-3">
                            <details>
                                <summary class="cursor-pointer text-muted">
                                    <small>
                                        @if($broadcast->selection_mode === 'include')
                                            Show selected users ({{ $excludedCount }})
                                        @else
                                            Show excluded users ({{ $excludedCount }})
                                        @endif
                                    </small>
                                </summary>
                                <div class="mt-2">
                                    @if(count($selectedUsers) > 0)
                                        <ul class="list-unstyled mb-0">
                                            @foreach($selectedUsers as $user)
                                                <li class="py-1">
                                                    <small>
                                                        <strong>{{ $user['full_name'] }}</strong>
                                                        <span class="text-muted">({{ $user['email'] }})</span>
                                                    </small>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <small class="text-muted">{{ __('No users selected') }}</small>
                                    @endif
                                </div>
                            </details>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-communication.css') }}?v={{ filemtime(public_path('css/sf-communication.css')) }}" rel="stylesheet" />
@endpush
