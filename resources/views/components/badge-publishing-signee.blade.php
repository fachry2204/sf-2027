@props(['status'])

@if($status == 'pending')
    <span class="badge bg-warning text-dark">{{ __('Sign Pending') }}</span>
@elseif($status == 'rejected')
    <span class="badge bg-danger text-light">{{ __('Sign Rejected') }}</span>
@elseif($status == 'accepted')
    <span class="badge bg-success text-light">{{ __('Sign Approved') }}</span>
@elseif($status == 'expired')
    <span class="badge bg-secondary">{{ __('Expired') }}</span>
@elseif($status == 'cancelled')
    <span class="badge bg-secondary">{{ __('Cancelled') }}</span>
@else
    <span class="badge bg-secondary">{{ ucfirst($status) }}</span>
@endif
