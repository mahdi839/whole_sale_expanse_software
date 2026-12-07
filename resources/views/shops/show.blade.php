<x-app-layout>
    <x-slot name="header">{{ $shop->name }}</x-slot>
    <div class="space-y-4">
        @include('partials.flash')
        <div class="bg-white border border-gray-200 rounded-xl p-5">
            <p class="text-sm text-gray-500">{{ $shop->address ?: 'No address' }}</p>
            <p class="text-sm text-gray-500 mt-1">{{ $shop->phone ?: 'No phone' }}</p>
            @if($shop->show_room_number)
                <p class="text-sm text-gray-500 mt-1">Show Room Number: {{ $shop->show_room_number }}</p>
            @endif
            <div class="grid grid-cols-2 gap-3 mt-4">
                <div class="bg-gray-50 rounded-lg p-3">
                    <p class="text-xs text-gray-400">Stock Qty</p>
                    <p class="font-semibold text-gray-800">{{ number_format($stockQty, 2) }}</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-3">
                    <p class="text-xs text-gray-400">Stock Value</p>
                    <p class="font-semibold text-green-600">BDT {{ number_format($stockValue, 2) }}</p>
                </div>
            </div>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-semibold text-gray-800">Shop Stock</p>
                    <p class="text-xs text-gray-400 mt-0.5">Available product stock in this shop</p>
                </div>
                <form method="GET" action="{{ route('shops.show', $shop) }}" class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                    <input type="text" name="search" value="{{ $search }}"
                        placeholder="Search product name or SKU"
                        class="h-10 px-3 text-sm bg-gray-50 border border-gray-200 rounded-lg w-full sm:w-72">
                    <button class="h-10 px-4 bg-gray-800 text-white rounded-lg text-sm">Search</button>
                    <a href="{{ route('shops.export.pdf', [$shop, 'search' => $search]) }}" class="h-10 px-4 bg-red-50 text-red-700 border border-red-200 rounded-lg text-sm inline-flex items-center justify-center">PDF</a>
                    @if($search)
                        <a href="{{ route('shops.show', $shop) }}" class="h-10 px-4 bg-cyan-600 text-white rounded-lg text-sm inline-flex items-center justify-center">Reset</a>
                    @endif
                </form>
            </div>
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50 border-b">
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-400">Product</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-400">Design Code</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-400">Available Stock</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-400">Stock Value</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($stocks as $stock)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($stock->product?->image)
                                        <img src="{{ Storage::url($stock->product->image) }}" alt="{{ $stock->product->product_name }}"
                                            class="product-zoom w-12 h-12 rounded-lg object-cover border border-gray-100 cursor-zoom-in shrink-0" loading="lazy" />
                                    @else
                                        <div class="w-12 h-12 rounded-lg bg-gray-100 border border-gray-100 flex items-center justify-center text-gray-300 shrink-0">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                            </svg>
                                        </div>
                                    @endif
                                    <span class="font-medium text-gray-800">{{ $stock->product?->product_name }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-gray-600">{{ $stock->product?->sku ?? '-' }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format($stock->stock_qty, 2) }}</td>
                            @if(auth()->user()->hasRole('Super Admin') || auth()->user()->is_admin)<td class="px-4 py-3 text-right">BDT {{ number_format((float) $stock->stock_qty * (float) ($stock->product?->purchase_price ?? 0), 2) }}</td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-gray-400">{{ $search ? 'No products match your search.' : 'No stock distributed.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if($stocks->hasPages())
                <div class="px-4 py-3 border-t bg-gray-50/50">{{ $stocks->links() }}</div>
            @endif
        </div>
        <div class="bg-white border border-gray-200 rounded-xl p-5">
            <div class="flex justify-between mb-3"><h3 class="font-semibold">Executives</h3><a class="text-blue-600 text-sm" href="{{ route('shops.executives', $shop) }}">Assign</a></div>
            <p class="text-sm text-gray-600">{{ $shop->users->pluck('name')->implode(', ') ?: 'No executives assigned.' }}</p>
        </div>
    </div>
@push('scripts')
<style>
    .medium-zoom-overlay { z-index: 80 !important; }
    .medium-zoom-image--opened { z-index: 81 !important; }
</style>
<script src="https://cdn.jsdelivr.net/npm/medium-zoom@1.1.0/dist/medium-zoom.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (!window.mediumZoom) return;

        mediumZoom('.product-zoom', {
            margin: 24,
            background: 'rgba(15, 23, 42, 0.92)',
            scrollOffset: 40,
        });
    });
</script>
@endpush
</x-app-layout>
