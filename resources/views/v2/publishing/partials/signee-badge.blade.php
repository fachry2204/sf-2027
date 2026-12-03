@props(['status', 'onBehalf' => false])

@if($status === 'pending')
    <span class="badge bg-warning text-dark">Awaiting signature</span>
@elseif($status === 'accepted')
    {{-- Never plain "Signed" when staff recorded it: the page must not claim the
         songwriter personally accepted. --}}
    <span class="badge bg-success text-light">{{ $onBehalf ? 'Signed by admin' : 'Signed' }}</span>
@elseif($status === 'rejected')
    <span class="badge bg-danger text-light">Rejected</span>
@elseif($status === 'expired')
    <span class="badge bg-secondary">Expired</span>
@elseif($status === 'cancelled')
    <span class="badge bg-secondary">Cancelled</span>
@else
    <span class="badge bg-secondary">{{ ucfirst($status) }}</span>
@endif
