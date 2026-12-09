<x-app-layout>
    <x-slot name="header">Sale Details</x-slot>

    @php
        $fmtQty = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.') ?: '0';
        $fmtMoney = fn ($n) => '৳'.number_format((float) $n, 2);

        // Qty of each sold item already taken back by approved returns.
        $approvedReturns = $sale->returns->where('return_status', 'approved');
        $returnedQtyByItem = $approvedReturns->flatMap->items
            ->filter(fn ($item) => $item->sale_item_id)
            ->groupBy('sale_item_id')
            ->map(fn ($items) => (float) $items->sum('qty'));
        $returnedQtyTotal = (float) $approvedReturns->flatMap->items->sum('qty');
        $returnedAmountTotal = (float) $approvedReturns->sum('return_amount');

        $returnTypeClass = fn ($type) => match ($type) {
            'refund' => 'bg-sky-50 text-sky-700 border-sky-100',
            'exchange' => 'bg-violet-50 text-violet-700 border-violet-100',
            default => 'bg-gray-100 text-gray-600 border-gray-200',
        };
        $returnStatusClass = fn ($status) => match ($status) {
            'approved' => 'bg-emerald-50 text-emerald-700 border-emerald-100',
            'rejected' => 'bg-red-50 text-red-700 border-red-100',
            default => 'bg-amber-50 text-amber-700 border-amber-100',
        };
    @endphp

    <div class="space-y-4 max-w-3xl mx-auto min-h-[calc(100vh-10rem)] flex flex-col justify-center">
        <nav class="flex items-center justify-center gap-1.5 text-xs text-gray-400">
            <a href="{{ route('sales.index') }}" class="hover:text-gray-600">Sales</a>
            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg>
            <span class="text-gray-600">{{ $sale->reference }}</span>
        </nav>

        <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
            <div class="px-6 py-4 border-b bg-gray-50/60 flex flex-col sm:flex-row justify-center sm:justify-between items-center gap-3 text-center sm:text-left">
                <div><h2 class="text-sm font-semibold">Sale Information</h2><p class="text-xs text-gray-400">{{ $sale->created_at->format('d M Y, h:i A') }}</p></div>
                @canany(['manage sales', 'edit sales'])
                    <a href="{{ route('sales.edit', $sale) }}" class="px-3 py-1.5 text-xs bg-blue-50 text-blue-700 rounded-lg">Edit Sale</a>
                @endcanany
            </div>
            <div class="p-6 space-y-6">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="bg-gray-50 p-4 rounded-xl"><p class="text-xs text-gray-500 uppercase">Customer</p><p class="font-medium">{{ $sale->customer?->full_name ?? 'Walk-in customer' }}</p></div>
                    <div class="bg-gray-50 p-4 rounded-xl"><p class="text-xs text-gray-500 uppercase">Cash Memo</p><p class="font-mono">{{ $sale->cash_memo ?? '—' }}</p></div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b"><th class="text-left py-2">Product</th><th class="text-left py-2">Design Code</th><th class="text-right w-24">Qty</th>@if($returnedQtyByItem->isNotEmpty())<th class="text-right w-24">Returned</th>@endif<th class="text-right w-32">Unit price</th><th class="text-right w-32">Total</th></tr></thead>
                        <tbody>
                            @foreach($sale->items as $item)
                                <tr class="border-b"><td class="py-2">{{ $item->product->product_name }}</td><td class="py-2 font-mono text-xs text-gray-600">{{ $item->product->sku ?: ($item->product->product_code ?: '-') }}</td><td class="text-right">{{ number_format($item->qty, 2) }}</td>@if($returnedQtyByItem->isNotEmpty())<td class="text-right">@if($returnedQtyByItem->has($item->id))<span class="inline-flex items-center h-6 px-2 rounded-full border text-[11px] font-semibold bg-orange-50 text-orange-700 border-orange-100">{{ $fmtQty($returnedQtyByItem->get($item->id)) }}</span>@else<span class="text-gray-300">—</span>@endif</td>@endif<td class="text-right">৳{{ number_format($item->price_on_sale, 2) }}</td><td class="text-right">৳{{ number_format($item->line_total, 2) }}</td></tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr><td colspan="{{ $returnedQtyByItem->isNotEmpty() ? 5 : 4 }}" class="text-right pt-3 font-medium">Subtotal</td><td class="text-right pt-3">৳{{ number_format($sale->items->sum('line_total'), 2) }}</td></tr>
                            <tr><td colspan="{{ $returnedQtyByItem->isNotEmpty() ? 5 : 4 }}" class="text-right">Discount</td><td class="text-right text-red-600">- ৳{{ number_format($sale->discount, 2) }}</td></tr>
                            <tr><td colspan="{{ $returnedQtyByItem->isNotEmpty() ? 5 : 4 }}" class="text-right">Add Money</td><td class="text-right text-indigo-600">+ ৳{{ number_format($sale->add_money, 2) }}</td></tr>
                            <tr><td colspan="{{ $returnedQtyByItem->isNotEmpty() ? 5 : 4 }}" class="text-right font-bold">Grand Total</td><td class="text-right font-bold text-blue-600">৳{{ number_format($sale->grand_total, 2) }}</td></tr>
                            <tr><td colspan="{{ $returnedQtyByItem->isNotEmpty() ? 5 : 4 }}" class="text-right text-green-600">Paid</td><td class="text-right text-green-600">৳{{ number_format($sale->paid, 2) }}</td></tr>
                            <tr><td colspan="{{ $returnedQtyByItem->isNotEmpty() ? 5 : 4 }}" class="text-right text-red-600">Due</td><td class="text-right text-red-600">৳{{ number_format($sale->due, 2) }}</td></tr>
                        </tfoot>
                    </table>
                </div>


                @if($sale->returns->isNotEmpty())
                    <div class="rounded-2xl border border-gray-200 overflow-hidden">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-4 py-3 bg-gradient-to-r from-orange-50 to-white border-b border-gray-100">
                            <div class="flex items-center gap-2.5">
                                <span class="flex items-center justify-center w-7 h-7 rounded-lg bg-orange-100 text-orange-700">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                </span>
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-700">Return History</p>
                                    <p class="text-[11px] text-gray-400">{{ $sale->returns->count() }} {{ \Illuminate\Support\Str::plural('return', $sale->returns->count()) }} from this sale</p>
                                </div>
                            </div>
                            @if($approvedReturns->isNotEmpty())
                                <p class="text-xs text-gray-500">
                                    Approved: <span class="font-semibold text-gray-800">{{ $fmtQty($returnedQtyTotal) }} qty</span>
                                    · <span class="font-semibold text-rose-700">{{ $fmtMoney($returnedAmountTotal) }}</span>
                                </p>
                            @endif
                        </div>

                        <ol class="divide-y divide-gray-100">
                            @foreach($sale->returns as $return)
                                <li class="px-4 py-3.5">
                                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <a href="{{ route('sale-returns.show', $return) }}" class="font-mono text-sm font-semibold text-blue-700 hover:underline">{{ $return->reference }}</a>
                                                <span class="inline-flex items-center h-5 px-2 rounded-full border text-[10px] font-semibold {{ $returnTypeClass($return->return_type) }}">{{ ucfirst($return->return_type) }}</span>
                                                <span class="inline-flex items-center h-5 px-2 rounded-full border text-[10px] font-semibold {{ $returnStatusClass($return->return_status) }}">{{ ucfirst($return->return_status) }}</span>
                                            </div>
                                            <p class="mt-1 text-xs text-gray-400">
                                                {{ optional($return->entry_date)->format('d M Y') ?: optional($return->created_at)->format('d M Y') }}
                                                @if($return->appliedSale)
                                                    · Credited in sale
                                                    <a href="{{ route('sales.show', $return->appliedSale) }}" class="text-blue-600 hover:underline">{{ $return->appliedSale->reference }}</a>
                                                @endif
                                            </p>
                                        </div>
                                        <p class="text-sm font-semibold text-rose-700 sm:text-right shrink-0">{{ $fmtMoney($return->return_amount) }}</p>
                                    </div>

                                    <ul class="mt-2 space-y-1">
                                        @foreach($return->items as $returnItem)
                                            <li class="flex items-center justify-between gap-3 text-xs bg-gray-50 rounded-lg px-3 py-1.5">
                                                <span class="text-gray-700 min-w-0 truncate">
                                                    {{ $returnItem->product?->product_name ?? 'Product' }}
                                                    @if($returnItem->product?->sku)
                                                        <span class="font-mono text-gray-400">· {{ $returnItem->product->sku }}</span>
                                                    @endif
                                                </span>
                                                <span class="shrink-0 text-gray-500">
                                                    <span class="font-semibold text-gray-800">{{ $fmtQty($returnItem->qty) }} qty</span> returned
                                                    @ {{ $fmtMoney($returnItem->price_on_sale) }}
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endif

                @if($sale->appliedReturns->isNotEmpty())
                    <div class="rounded-2xl border border-teal-100 bg-teal-50/40 px-4 py-3">
                        <p class="text-xs font-semibold uppercase tracking-wider text-teal-800">Return credit used in this sale</p>
                        <ul class="mt-2 space-y-1.5">
                            @foreach($sale->appliedReturns as $applied)
                                <li class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <span class="text-gray-600">
                                        <a href="{{ route('sale-returns.show', $applied) }}" class="font-mono font-semibold text-blue-700 hover:underline">{{ $applied->reference }}</a>
                                        @if($applied->sale)
                                            · from sale <a href="{{ route('sales.show', $applied->sale) }}" class="text-blue-600 hover:underline">{{ $applied->sale->reference }}</a>
                                        @endif
                                        · {{ $applied->items->map(fn ($i) => ($i->product?->product_name ?? 'Product').' × '.$fmtQty($i->qty))->implode(', ') }}
                                    </span>
                                    <span class="font-semibold text-teal-800">- {{ $fmtMoney($applied->return_amount) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="grid grid-cols-2 gap-4">
                    <div><p class="text-xs text-gray-500">Payment Status</p><span @class(['inline-block px-2 py-0.5 rounded-full text-xs font-medium','bg-green-50 text-green-700'=> $sale->payment_status=='paid','bg-amber-50 text-amber-700'=> $sale->payment_status=='partial','bg-red-50 text-red-700'=> $sale->payment_status=='due'])>{{ ucfirst($sale->payment_status) }}</span></div>
                    <div><p class="text-xs text-gray-500">Payment Method</p><p>{{ $sale->payment_method ?? '—' }}</p></div>
                </div>

                @if($sale->note)
                    <div class="bg-amber-50 p-4 rounded-xl"><p class="text-xs text-amber-700 uppercase">Note</p><p class="text-sm">{{ $sale->note }}</p></div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
