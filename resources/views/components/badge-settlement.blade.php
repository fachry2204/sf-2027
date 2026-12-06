@props(['status', 'merged' => false])


@if($status == 'pending')
    <span class="badge bg-warning text-dark">{{ __('Pending') }}</span>
@elseif($status == 'carried_over' && $merged)
    <span class="badge bg-secondary">{{ __('Merged') }}</span>
@elseif($status == 'carried_over')
    <span class="badge bg-danger text-light">{{ __('Carried Over') }}</span>
@elseif($status == 'transferred')
    <span class="badge bg-success text-light">{{ __('Transferred') }}</span>
@else
    <span class="badge bg-secondary">{{ ucfirst($status) }}</span>
@endif