@props(['sheet'])

<div class="card rounded-4">
    <div class="card-body p-4">
        <h6 class="fw-bold mb-1">{{ __('Split sheet :number', ['number' => $sheet->internal_number]) }}</h6>
        <div class="text-muted small mb-3">{{ __('State: :state', ['state' => ucfirst($sheet->state)]) }}</div>
        <table class="table table-sm mb-0">
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Role') }}</th><th class="text-end">{{ __('Share') }}</th></tr></thead>
            <tbody>
                @foreach($sheet->members as $member)
                    <tr>
                        <td>{{ $member->name }}</td>
                        <td>{{ \App\Enums\SongwriterRole::tryFrom($member->role)?->label() ?? $member->role }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format($member->share, 2), '0'), '.') }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
