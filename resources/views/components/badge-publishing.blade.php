@props(['status'])

@if($status == 'draft')
    <span class="badge bg-secondary">{{ __('Draft') }}</span>
@elseif($status == 'pending')
    <span class="badge bg-warning text-dark">{{ __('Pending') }}</span>
@elseif($status == 'review')
    <span class="badge bg-warning text-dark">{{ __('Under Review') }}</span>
@elseif($status == 'rejected')
    <span class="badge bg-danger text-light">{{ __('Rejected') }}</span>
@elseif($status == 'completed')
    <span class="badge bg-success text-light">{{ __('Completed') }}</span>
@elseif($status == 'expired')
    <span class="badge bg-secondary">{{ __('Expired') }}</span>
@elseif($status == 'cancelled')
    <span class="badge bg-secondary">{{ __('Cancelled') }}</span>
@else
    <span class="badge bg-secondary">{{ ucfirst($status) }}</span>
@endif
