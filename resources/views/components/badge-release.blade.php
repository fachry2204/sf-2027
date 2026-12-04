@props(['status'])

@if($status == 'draft')
    <span class="badge bg-secondary">{{ __('Draft') }}</span>
@elseif($status == 'pending')
    <span class="badge bg-warning text-dark">{{ __('Pending') }}</span>
@elseif($status == 'review')
    <span class="badge release-status-review">{{ __('Under Review') }}</span>
@elseif($status == 'revision')
    <span class="badge release-status-revision">{{ __('Revision') }}</span>
@elseif($status == 'rejected')
    <span class="badge bg-danger text-light">{{ __('Rejected') }}</span>
@elseif($status == 'completed')
    <span class="badge bg-success text-light">{{ __('Completed') }}</span>
@elseif($status == 'released')
    <span class="badge bg-success text-light">{{ __('Published') }}</span>
@elseif($status == 'uploading')
    <span class="badge bg-info text-dark">{{ __('Upload DSP') }}</span>
@else
    <span class="badge bg-secondary">{{ ucfirst($status) }}</span>
@endif
