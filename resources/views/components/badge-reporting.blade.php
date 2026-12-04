@props(['status'])

@if($status == 'pending_import')
    <span class="badge bg-warning text-dark">{{ __('Pending Import') }}</span>
@elseif($status == 'pending_review')
    <span class="badge bg-warning text-dark">{{ __('Pending Review') }}</span>
@elseif($status == 'pending_rate')
    <span class="badge bg-warning text-dark">{{ __('Pending Rate') }}</span>
@elseif($status == 'pending_calculation')
    <span class="badge bg-warning text-dark">{{ __('Pending Calculation') }}</span>
@elseif($status == 'failed')
    <span class="badge bg-danger text-light">{{ __('Failed') }}</span>
@elseif($status == 'completed')
    <span class="badge bg-success text-light">{{ __('Completed') }}</span>
@else
    <span class="badge bg-secondary">{{ ucfirst($status) }}</span>
@endif