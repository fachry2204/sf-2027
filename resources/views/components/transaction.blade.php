@include('components.tx-detail', [
    'doc' => $transaction,
    'rows' => $transaction->items->map(fn ($item) => [
        'label' => \Carbon\Carbon::create($transaction->year, (int) $item->month, 1)->translatedFormat('F Y'),
        'amount' => $item->amount,
    ])->values(),
    'subtotal' => $transaction->subtotal,
    'carried' => $transaction->carryover,
    'tax' => $transaction->tax,
    'total' => $transaction->total,
])
