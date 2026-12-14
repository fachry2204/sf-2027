@php
    $revenue = $settlement->items->where('type', 'revenue');
    // Carried items keep their original month in the description ("Royalty October 2025"); group them by quarter.
    $carriedFrom = $settlement->items->where('type', 'carried_over')->groupBy(function ($item) {
        $time = strtotime(str_replace(['Royalty ', \App\Models\Settlement\Settlement::FOLLOW_UP], '', $item->description));
        return $time ? 'Q' . ceil(date('n', $time) / 3) . ' ' . date('Y', $time) : null;
    })->filter(fn ($items, $key) => $key !== '' && round($items->sum('amount')) != 0)->map(fn ($items) => $items->sum('amount'));
@endphp
@include('components.tx-detail', [
    'doc' => $settlement,
    'rows' => $revenue->map(fn ($item) => ['label' => $item->description, 'gross' => $item->gross, 'aggregator' => $item->aggregator, 'amount' => $item->amount])->values(),
    'subtotal' => $revenue->sum('amount'),
    'carriedFrom' => $carriedFrom,
    'carried' => $settlement->items->where('type', 'carried_over')->sum('amount'),
    'tax' => $settlement->tax,
    'total' => $settlement->total,
    'canUpload' => (bool) auth()->user()?->can('manage-generated-transactions'),
])
