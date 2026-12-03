@props(['status'])

@if($status === 'open')
    <span class="badge bg-warning text-dark">Awaiting signatures</span>
@elseif($status === 'completed')
    <span class="badge bg-success text-light">All signed</span>
@elseif($status === 'rejected')
    <span class="badge bg-danger text-light">Rejected by a songwriter</span>
@elseif($status === 'admin_rejected')
    <span class="badge bg-danger text-light">Rejected by admin</span>
@elseif($status === 'expired')
    <span class="badge bg-secondary">Expired</span>
@elseif($status === 'cancelled')
    <span class="badge bg-secondary">Cancelled</span>
@else
    <span class="badge bg-secondary">{{ ucfirst($status) }}</span>
@endif
