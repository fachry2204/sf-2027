@props(['writers'])

<div class="card rounded-4">
    <div class="card-body p-4">
        <h6 class="fw-bold mb-3">{{ __('Songwriters & signing') }}</h6>
        <div class="alert alert-secondary py-2 small">
            {{ __('No signing round was opened for this request, so no songwriter has signed. The list below is the current roster.') }}
        </div>
        <table class="table table-striped align-middle mb-0">
            <thead>
                <tr>
                    <th class="text-muted small" style="width: 3rem;">#</th>
                    <th>{{ __('Songwriter') }}</th>
                    <th>{{ __('Role') }}</th>
                    <th class="text-end">{{ __('Share') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($writers as $index => $writer)
                    <tr>
                        <td class="text-muted">{{ $index + 1 }}</td>
                        <td>
                            <div class="fw-semibold">{{ $writer['name'] ?? '' }}</div>
                            <div class="text-muted small">{{ $writer['email'] ?? '' }}</div>
                        </td>
                        <td>{{ \App\Enums\SongwriterRole::tryFrom($writer['role'] ?? '')?->label() ?? ($writer['role'] ?? '') }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format((float) ($writer['share'] ?? 0), 2), '0'), '.') }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="text-muted">{{ __('No songwriters recorded.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
