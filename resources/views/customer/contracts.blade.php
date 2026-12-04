@extends('layouts.app')
@section('title')
My Contracts
@endsection
@section('header')
    {{-- Breadcrumbs --}}
    <div class="d-flex flex-row align-items-center justify-content-between">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}">{{ __('Home') }}</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('profile') }}">{{ __('My Profile') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ __('My Contracts') }}</li>
                </ol>
            </nav>
        </div>
    </div>
    <div class="d-flex flex-row align-items-center justify-content-between mb-5">
        <h4 class="mb-0 fs-2">{{ __('My Contracts') }}</h4>
    </div>
@endsection
@section('content')

    @php
        $types = [
            'aggregator' => 'Aggregator',
            'publishing' => 'Publishing',
            'mcn' => 'Multi-Channel Network',
        ];
    @endphp

    <div class="card shadow-sm border-0">
        <div class="card-body p-4">
            @if ($contracts->count() > 0)
                <div class="table-responsive">
                    <table class="table table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>{{ __('Document Number') }}</th>
                                <th>{{ __('Type') }}</th>
                                <th>{{ __('Date Created') }}</th>
                                <th class="text-end">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($contracts as $contract)
                                <tr>
                                    <td>
                                        {{ $contract->docnum ?: '-' }}
                                        @if ($contract->type == 'publishing')
                                            {{-- Which songs it covers: the whole catalogue for an
                                                 agreement raised against the profile, one song for
                                                 one raised from a request. --}}
                                            <small class="d-block text-muted">{{ $contract->subject }}</small>
                                        @endif
                                    </td>
                                    <td>{{ $types[$contract->type] ?? $contract->type }}</td>
                                    <td>{{ $contract->created_at?->format('d F Y') ?: '-' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('profile.contract.retrieve', ['id' => $contract->id]) }}" target="_blank" class="btn btn-outline-primary btn-sm">
                                            {{ $contract->file ? 'View Signed Copy' : 'View Contract' }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="d-flex align-items-center justify-content-center w-100" style="height: 200px">
                    <h6 class="text-muted">{{ __('No documents found') }}</h6>
                </div>
            @endif
        </div>
    </div>

@endsection
