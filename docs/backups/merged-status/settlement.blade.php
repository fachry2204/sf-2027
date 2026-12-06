@php
    $revenue = $settlement->items->where('type', 'revenue');
@endphp
@include('components.tx-detail', [
    'doc' => $settlement,
    'rows' => $revenue->map(fn ($item) => ['label' => $item->description, 'gross' => $item->gross, 'aggregator' => $item->aggregator, 'amount' => $item->amount])->values(),
    'subtotal' => $revenue->sum('amount'),
    'carried' => $settlement->items->where('type', 'carried_over')->sum('amount'),
    'tax' => $settlement->tax,
    'total' => $settlement->total,
    'canUpload' => (bool) auth()->user()?->can('manage-generated-transactions'),
])
