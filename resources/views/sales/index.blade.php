<x-app-layout>
    <x-slot name="header">Sales</x-slot>

    @php
        // "Returned (Credit)" / "Returned (Credit, Exchange)" from the sale's approved returns.
        $saleStatusLabel = function ($sale) {
            if (blank($sale->status)) {
                return 'N/A';
            }

            $label = ucfirst($sale->status);

            if ($sale->status === 'returned' && $sale->relationLoaded('returns')) {
                $types = $sale->returns->pluck('return_type')->filter()->unique()
                    ->map(fn ($type) => ucfirst($type))->implode(', ');

                if ($types !== '') {
                    $label .= ' ('.$types.')';
                }
            }

            return $label;
        };

        // Look only: shared classes for this page.
        $fieldClass = 'h-10 w-full min-w-0 px-3 text-sm bg-white border border-gray-200 rounded-xl shadow-sm text-gray-700 focus:outline-none focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-400 transition';
        $statCardClass = 'relative overflow-hidden rounded-2xl border p-4 shadow-sm';
        $statLabelClass = 'text-[11px] font-semibold uppercase tracking-wider';
        $statValueClass = 'mt-1.5 text-lg font-semibold break-words';
        $isAdminViewer = auth()->user()->hasRole('Super Admin') || auth()->user()->is_admin;
    @endphp

    <div class="space-y-5">
        @if (session('success'))
            <div class="flex items-center gap-2.5 px-4 py-3 text-sm text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-2xl">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                {{ session('success') }}
            </div>
        @endif

        {{-- Header --}}
        <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#130f55] via-[#3726b0] to-[#2563eb] text-white p-5 sm:p-6 shadow-lg shadow-indigo-900/10">
            <div class="absolute -right-10 -top-12 w-40 h-40 rounded-full bg-white/10 blur-2xl"></div>
            <div class="absolute right-32 -bottom-16 w-48 h-48 rounded-full bg-violet-300/20 blur-3xl"></div>
            <div class="relative flex flex-col lg:flex-row lg:items-end justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-[11px] uppercase tracking-widest text-violet-200/90 font-semibold">Sales</p>
                    <h2 class="mt-1 text-2xl sm:text-3xl font-semibold tracking-tight">Sales overview</h2>
                    <p class="mt-1.5 text-sm text-white/75">
                        {{ number_format($totals->total_sales ?? 0) }} {{ \Illuminate\Support\Str::plural('sale', (int) ($totals->total_sales ?? 0)) }}
                        @if(($filters['date_from'] ?? null) || ($filters['date_to'] ?? null))
                            · {{ $filters['date_from'] ?: '…' }} to {{ $filters['date_to'] ?: '…' }}
                        @endif
                    </p>
                </div>

                <div class="grid grid-cols-3 sm:flex sm:flex-wrap gap-2">
                    <a href="{{ route('sales.export', request()->query()) }}"
                        class="h-10 px-4 inline-flex items-center justify-center gap-1.5 text-sm font-medium text-white bg-white/10 border border-white/20 rounded-xl hover:bg-white/20 backdrop-blur transition">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        CSV
                    </a>
                    <a href="{{ route('sales.export', array_merge(request()->query(), ['format' => 'pdf'])) }}"
                        class="h-10 px-4 inline-flex items-center justify-center gap-1.5 text-sm font-medium text-white bg-white/10 border border-white/20 rounded-xl hover:bg-white/20 backdrop-blur transition">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        PDF
                    </a>
                    @canany(['manage sales', 'create sales'])
                        <a href="{{ route('sales.create') }}"
                            class="h-10 px-4 inline-flex items-center justify-center gap-1.5 text-sm font-semibold text-indigo-700 bg-white rounded-xl shadow-md hover:bg-indigo-50 transition">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M12 4v16m8-8H4"/></svg>
                            New Sale
                        </a>
                    @endcanany
                </div>
            </div>
        </div>

        {{-- Filters: one line on wide screens --}}
        <div class="rounded-2xl border border-indigo-100 bg-gradient-to-br from-indigo-50/80 via-white to-sky-50/70 p-3 sm:p-4 shadow-sm">
            <form method="GET" action="{{ route('sales.index') }}"
                class="grid grid-cols-2 md:grid-cols-3 xl:flex xl:items-center gap-2.5">
                <div class="relative col-span-2 md:col-span-3 xl:flex-[1.7] min-w-0">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 21l-4.35-4.35M11 18a7 7 0 100-14 7 7 0 000 14z"/></svg>
                    <input type="text" name="search" value="{{ request('search') }}"
                        placeholder="Reference, customer, bank details..."
                        class="{{ $fieldClass }} pl-9">
                </div>

                <select name="payment_status" class="{{ $fieldClass }} xl:flex-1">
                    <option value="">Payment status</option>
                    <option value="due" @selected(request('payment_status') == 'due')>Due</option>
                    <option value="paid" @selected(request('payment_status') == 'paid')>Paid</option>
                    <option value="partial" @selected(request('payment_status') == 'partial')>Partial</option>
                </select>

                <select name="status" class="{{ $fieldClass }} xl:flex-1">
                    <option value="">Sale status</option>
                    <option value="success" @selected(request('status') == 'success')>Success</option>
                    <option value="returned" @selected(request('status') == 'returned')>Returned</option>
                </select>

                @if(auth()->user()->canManageAllShops())
                    <select name="shop_id" class="{{ $fieldClass }} xl:flex-1">
                        <option value="">All shops</option>
                        @foreach($shops as $shop)
                            <option value="{{ $shop->id }}" @selected(request('shop_id') == $shop->id)>{{ $shop->displayLabel() }}</option>
                        @endforeach
                    </select>
                @endif

                <label class="flex items-center h-10 min-w-0 bg-white border border-gray-200 rounded-xl shadow-sm focus-within:ring-4 focus-within:ring-indigo-500/10 focus-within:border-indigo-400 transition xl:flex-1">
                    <span class="pl-3 pr-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400 shrink-0">From</span>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"
                        class="flex-1 min-w-0 h-full pr-2 text-sm text-gray-700 bg-transparent border-0 rounded-xl focus:ring-0 focus:outline-none">
                </label>

                <label class="flex items-center h-10 min-w-0 bg-white border border-gray-200 rounded-xl shadow-sm focus-within:ring-4 focus-within:ring-indigo-500/10 focus-within:border-indigo-400 transition xl:flex-1">
                    <span class="pl-3 pr-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400 shrink-0">To</span>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"
                        class="flex-1 min-w-0 h-full pr-2 text-sm text-gray-700 bg-transparent border-0 rounded-xl focus:ring-0 focus:outline-none">
                </label>

                <div class="col-span-2 md:col-span-1 flex gap-2 xl:flex-none">
                    <button type="submit"
                        class="h-10 flex-1 xl:flex-none px-4 inline-flex items-center justify-center gap-1.5 text-sm font-semibold text-white bg-gray-900 rounded-xl shadow-sm hover:bg-gray-800 transition">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M3 4h18l-7 8v6l-4 2v-8L3 4z"/></svg>
                        Filter
                    </button>
                    <a href="{{ route('sales.index') }}"
                        class="h-10 flex-1 xl:flex-none px-4 inline-flex items-center justify-center text-sm font-medium text-gray-600 bg-white border border-gray-200 rounded-xl shadow-sm hover:bg-gray-50 transition">
                        Reset
                    </a>
                </div>
            </form>
        </div>

        {{-- Totals summary --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-9 gap-3">
            <div class="{{ $statCardClass }} bg-gradient-to-br from-slate-100/80 to-white border-slate-200">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-slate-400 to-slate-600"></span>
                <p class="{{ $statLabelClass }} text-slate-500">Total Sales</p>
                <p class="{{ $statValueClass }} text-slate-800">{{ number_format($totals->total_sales ?? 0) }}</p>
            </div>
            <div class="{{ $statCardClass }} bg-gradient-to-br from-blue-50 to-white border-blue-100">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-blue-400 to-blue-600"></span>
                <p class="{{ $statLabelClass }} text-blue-500">Grand Total</p>
                <p class="{{ $statValueClass }} text-blue-700">{{ number_format($totals->total_amount ?? 0, 2) }}</p>
            </div>
            <div class="{{ $statCardClass }} bg-gradient-to-br from-indigo-50 to-white border-indigo-100">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-400 to-indigo-600"></span>
                <p class="{{ $statLabelClass }} text-indigo-500">Add Money</p>
                <p class="{{ $statValueClass }} text-indigo-700">৳{{ number_format($totals->total_add_money ?? 0, 2) }}</p>
            </div>
            <div class="{{ $statCardClass }} bg-gradient-to-br from-emerald-50 to-white border-emerald-100">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-400 to-emerald-600"></span>
                <p class="{{ $statLabelClass }} text-emerald-600">Total Paid</p>
                <p class="{{ $statValueClass }} text-emerald-700">{{ number_format($totals->total_paid ?? 0, 2) }}</p>
            </div>
            <div class="{{ $statCardClass }} bg-gradient-to-br from-red-50 to-white border-red-100">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-red-400 to-red-600"></span>
                <p class="{{ $statLabelClass }} text-red-500">Total Due</p>
                <p class="{{ $statValueClass }} text-red-700">{{ number_format($totals->total_due ?? 0, 2) }}</p>
            </div>
            <div class="{{ $statCardClass }} bg-gradient-to-br from-orange-50 to-white border-orange-100">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-orange-400 to-orange-600"></span>
                <p class="{{ $statLabelClass }} text-orange-500">Return Amount</p>
                <p class="{{ $statValueClass }} text-orange-700">৳{{ number_format($totals->total_return_amount ?? 0, 2) }}</p>
            </div>
            <div class="{{ $statCardClass }} bg-gradient-to-br from-violet-50 to-white border-violet-100">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-violet-400 to-violet-600"></span>
                <p class="{{ $statLabelClass }} text-violet-500">Sold Product Qty</p>
                <p class="{{ $statValueClass }} text-violet-700">{{ number_format($totals->total_sell_qty ?? 0, 2) }}</p>
            </div>
            <div class="{{ $statCardClass }} bg-gradient-to-br from-cyan-50 to-white border-cyan-100">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-cyan-400 to-cyan-600"></span>
                <p class="{{ $statLabelClass }} text-cyan-600">Total Stock</p>
                <p class="{{ $statValueClass }} text-cyan-700">{{ number_format($totals->total_stock ?? 0, 2) }}</p>
            </div>
            <div class="{{ $statCardClass }} bg-gradient-to-br from-fuchsia-50 to-white border-fuchsia-100">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-fuchsia-400 to-fuchsia-600"></span>
                <p class="{{ $statLabelClass }} text-fuchsia-500">Total Expense</p>
                <p class="{{ $statValueClass }} text-fuchsia-700">৳{{ number_format($totals->total_expense ?? 0, 2) }}</p>
            </div>
        </div>

        {{-- Mobile cards --}}
        <div class="sm:hidden space-y-3">
            @forelse($sales as $sale)
                @php
                    $phone = $sale->customer?->phone ? preg_replace('/[^0-9]/', '', $sale->customer->phone) : null;
                    $customerTotalDue = (float) ($sale->customer?->due ?? $sale->due);
                    $waMessage = urlencode(
                        'Hello ' . ($sale->customer?->full_name ?? 'Customer') .
                        ', your invoice ' . $sale->reference .
                        '. Total: ৳' . number_format($sale->grand_total, 2) .
                        ', Paid: ৳' . number_format($sale->paid, 2) .
                        ', Due: ৳' . number_format($sale->due, 2) .
                        ', Your Total Due: ৳' . number_format($customerTotalDue, 2)
                    );
                @endphp

                <div @class([
                    'border rounded-2xl p-4 space-y-3 shadow-sm',
                    'bg-indigo-50/40 border-indigo-100' => $loop->odd,
                    'bg-white border-gray-200' => $loop->even,
                ])>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('sales.show', $sale) }}"
                                class="inline-flex items-center px-2 py-0.5 bg-violet-100/70 text-violet-700 rounded-md text-xs font-mono font-semibold break-all">
                                {{ $sale->reference }}
                            </a>
                            <div class="text-xs text-gray-500 mt-1">{{ $sale->shop?->name ?? '-' }}</div>
                            <div class="text-xs text-gray-400">{{ $sale->created_at->format('d M Y') }}</div>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <a href="{{ route('sales.show', $sale) }}"
                               title="View sale"
                               class="h-9 w-9 inline-flex items-center justify-center text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </a>
                            <details class="relative">
                            <summary class="list-none cursor-pointer h-9 px-3 inline-flex items-center gap-1.5 text-xs font-medium text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50">
                                Actions
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                    <path d="m6 9 6 6 6-6"/>
                                </svg>
                            </summary>

                            <div class="absolute right-0 mt-2 w-44 bg-white border border-gray-200 rounded-xl shadow-lg z-30 overflow-hidden">
                                @if($phone)
                                    <a href="https://wa.me/{{ $phone }}?text={{ $waMessage }}" target="_blank"
                                       class="flex items-center gap-2 px-3 py-2 text-xs text-green-700 hover:bg-green-50">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 32 32">
                                            <path d="M16.04 3C9.41 3 4.02 8.39 4.02 15.02c0 2.12.56 4.19 1.62 6.01L4 29l8.18-1.61a12.02 12.02 0 0 0 3.86.64h.01c6.63 0 12.02-5.39 12.02-12.02C28.07 8.39 22.67 3 16.04 3zm0 22.84h-.01c-1.23 0-2.44-.22-3.58-.66l-.26-.1-4.86.96.98-4.73-.17-.28a9.84 9.84 0 0 1-1.51-5.22c0-5.42 4.41-9.83 9.84-9.83 2.63 0 5.1 1.03 6.96 2.89a9.77 9.77 0 0 1 2.88 6.95c0 5.42-4.41 9.83-9.84 9.83zm5.39-7.36c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.95 1.17-.18.2-.35.22-.65.07-.3-.15-1.25-.46-2.39-1.47-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.05 1.03-1.05 2.51s1.07 2.9 1.22 3.1c.15.2 2.11 3.22 5.11 4.52.71.31 1.27.49 1.7.63.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.41.25-.69.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35z"/>
                                        </svg>
                                        WhatsApp
                                    </a>
                                @endif

                                <a href="{{ route('sales.show', $sale) }}" class="flex items-center gap-2 px-3 py-2 text-xs text-gray-700 hover:bg-gray-50">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                    View
                                </a>

                                @canany(['manage sales', 'edit sales'])
                                    <a href="{{ route('sales.edit', $sale) }}" class="flex items-center gap-2 px-3 py-2 text-xs text-blue-700 hover:bg-blue-50">Edit</a>
                                @endcanany
                                <a href="{{ route('sales.invoice', $sale) }}" target="_blank" class="flex items-center gap-2 px-3 py-2 text-xs text-purple-700 hover:bg-purple-50">PDF</a>
                                <a href="{{ route('sales.invoice', $sale) }}?print=1" target="_blank" class="flex items-center gap-2 px-3 py-2 text-xs text-gray-700 hover:bg-gray-50">Print</a>

                                @canany(['manage sales', 'delete sales'])
                                    <form method="POST" action="{{ route('sales.destroy', $sale) }}" onsubmit="return confirm('Delete sale?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="w-full text-left px-3 py-2 text-xs text-red-700 hover:bg-red-50">
                                            Delete
                                        </button>
                                    </form>
                                @endcanany
                            </div>
                            </details>
                        </div>
                    </div>

                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Customer</p>
                        <p class="text-sm font-medium text-gray-800 break-words">
                            {{ $sale->customer?->full_name ?? 'N/A' }}</p>
                        <p class="text-xs text-gray-500 break-words">
                            {{ $sale->customer?->address ?: '-' }}
                        </p>
                    </div>

                    @if ($sale->bell_no)
                        <div class="flex flex-wrap gap-2 text-xs">
                            <span class="px-2 py-0.5 bg-amber-50 text-amber-700 border border-amber-100 rounded-md font-mono">Bell:
                                {{ $sale->bell_no }}</span>
                        </div>
                    @endif

                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Products</p>
                        <div class="space-y-1.5">
                            @foreach ($sale->items->take(2) as $item)
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="text-gray-700 break-words min-w-0">
                                        {{ $item->product->product_name }}
                                        <span class="text-gray-400">{{ $item->qty }}</span>
                                    </span>
                                    <span class="shrink-0 text-right text-gray-500 font-mono">
                                        @if($isAdminViewer)<span class="block">P: {{ number_format($item->cost_price ?? $item->product?->purchase_price ?? 0, 2) }}</span>@endif
                                        <span class="block">S: {{ number_format($item->price_on_sale, 2) }}/pc</span>
                                    </span>
                                </div>
                            @endforeach
                            @if ($sale->items->count() > 2)
                                <details class="group">
                                    <summary class="list-none cursor-pointer inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-700">
                                        <span class="group-open:hidden">See more</span>
                                        <span class="hidden group-open:inline">See less</span>
                                        <span class="text-gray-400">({{ $sale->items->count() - 2 }})</span>
                                    </summary>
                                    <div class="mt-1.5 space-y-1.5">
                                        @foreach ($sale->items->skip(2) as $item)
                                            <div class="flex items-center justify-between gap-2 text-xs">
                                                <span class="text-gray-700 break-words min-w-0">
                                                    {{ $item->product->product_name }}
                                                    <span class="text-gray-400">{{ $item->qty }}</span>
                                                </span>
                                                <span class="shrink-0 text-right text-gray-500 font-mono">
                                                    @if($isAdminViewer)<span class="block">P: {{ number_format($item->cost_price ?? $item->product?->purchase_price ?? 0, 2) }}</span>@endif
                                                    <span class="block">S: {{ number_format($item->price_on_sale, 2) }}/pc</span>
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </div>
                    </div>

                    {{-- Grand total / paid / due together --}}
                    <div class="rounded-xl bg-white border border-gray-100 divide-y divide-gray-100 text-xs">
                        <div class="flex items-center justify-between px-3 py-2">
                            <span class="text-gray-400">Total</span>
                            <span class="font-semibold text-blue-700">৳{{ number_format($sale->grand_total, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between px-3 py-2">
                            <span class="text-gray-400">Paid</span>
                            <span class="font-medium text-emerald-600">৳{{ number_format($sale->paid, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between px-3 py-2">
                            <span class="text-gray-400">Due</span>
                            <span class="font-medium text-red-600">৳{{ number_format($sale->due, 2) }}</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <div class="bg-white border border-gray-100 rounded-xl p-2">
                            <p class="text-gray-400">Add Money</p>
                            <p class="mt-1 font-medium text-indigo-600 break-words">৳{{ number_format($sale->add_money, 2) }}</p>
                        </div>
                        <div class="bg-white border border-gray-100 rounded-xl p-2">
                            <p class="text-gray-400">Return</p>
                            <p class="mt-1 font-medium text-orange-600 break-words">৳{{ number_format($sale->return_amount, 2) }}</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <span @class([
                            'px-2 py-1 rounded-full text-xs font-medium',
                            'bg-green-50 text-green-700' => $sale->payment_status === 'paid',
                            'bg-amber-50 text-amber-700' => $sale->payment_status === 'partial',
                            'bg-red-50 text-red-700' => $sale->payment_status === 'due',
                        ])>{{ ucfirst($sale->payment_status) }}</span>

                        @if ($sale->payment_method)
                            <span class="px-2 py-1 rounded-full text-xs font-medium bg-blue-50 text-blue-700">
                                {{ $sale->payment_method }}
                            </span>
                        @endif

                        <span @class([
                            'px-2 py-1 rounded-full text-xs font-medium',
                            'bg-green-50 text-green-700' => $sale->status === 'success',
                            'bg-orange-50 text-orange-700' => $sale->status === 'returned',
                            'bg-gray-100 text-gray-600' => blank($sale->status),
                        ])>{{ $saleStatusLabel($sale) }}</span>
                    </div>

                    @if ($sale->payment_method === 'Bank' && ($sale->bank || $sale->bank_details))
                        <div class="text-xs text-gray-600 bg-blue-50 rounded-xl p-2">
                            @if ($sale->bank)
                                <div><span class="font-medium text-blue-700">Bank:</span> {{ $sale->bank }}</div>
                            @endif
                            @if ($sale->bank_details)
                                <div><span class="font-medium text-blue-700">Details:</span> {{ $sale->bank_details }}</div>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="bg-white border border-gray-200 rounded-2xl px-5 py-16 text-center text-gray-400">
                    No sales found.
                    @canany(['manage sales', 'create sales'])
                        <a href="{{ route('sales.create') }}" class="text-indigo-600 hover:underline">Create first sale</a>
                    @endcanany
                </div>
            @endforelse
        </div>

        {{-- Desktop table --}}
        <div class="hidden sm:block bg-white border border-gray-200 rounded-2xl shadow-sm overflow-visible">
            <div class="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-gray-100">
                <div class="flex items-center gap-2.5">
                    <span class="flex items-center justify-center w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    </span>
                    <h3 class="text-sm font-semibold text-gray-900">Sales list</h3>
                </div>
                @if ($sales->total())
                    <span class="text-xs text-gray-400">Showing {{ $sales->firstItem() }}–{{ $sales->lastItem() }} of {{ $sales->total() }}</span>
                @endif
            </div>

            <div class="overflow-x-auto overflow-y-visible">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-gradient-to-r from-slate-50 via-indigo-50/50 to-slate-50 border-b border-gray-200">
                            <th class="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500">Reference / Shop</th>
                            <th class="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500">Customer</th>
                            {{-- <th class="px-4 py-3 text-right text-xs font-medium text-gray-400">Purchase Price</th>
                            <th class="px-4 py-3 text-right text-xs font-medium text-gray-400">Unit Price</th> --}}
                            <th class="px-4 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-500">Total / Paid / Due</th>
                            <th class="px-4 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-500">Add Money</th>
                            <th class="px-4 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-500">Return</th>
                            <th class="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500">Refs</th>
                            <th class="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500">Payment</th>
                            <th class="px-4 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500">Status</th>
                            <th class="px-4 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-gray-500">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($sales as $sale)
                            @php
                                $phone = $sale->customer?->phone ? preg_replace('/[^0-9]/', '', $sale->customer->phone) : null;
                                $customerTotalDue = (float) ($sale->customer?->due ?? $sale->due);
                                $waMessage = urlencode(
                                    'Hello ' . ($sale->customer?->full_name ?? 'Customer') .
                                    ', your invoice ' . $sale->reference .
                                    '. Total: ৳' . number_format($sale->grand_total, 2) .
                                    ', Paid: ৳' . number_format($sale->paid, 2) .
                                    ', Due: ৳' . number_format($sale->due, 2) .
                                    ', Your Total Due: ৳' . number_format($customerTotalDue, 2)
                                );
                            @endphp

                            <tr @class([
                                'align-top transition-colors hover:bg-indigo-50/70',
                                'bg-indigo-50/30' => $loop->odd,
                                'bg-white' => $loop->even,
                            ])>
                                <td class="px-4 py-3">
                                    <a href="{{ route('sales.show', $sale) }}"
                                        class="inline-flex px-2 py-0.5 bg-violet-100/70 text-violet-700 rounded-md text-xs font-mono font-semibold hover:bg-violet-100">
                                        {{ $sale->reference }}
                                    </a>
                                    <span class="mt-1 flex items-center gap-1 text-xs text-gray-500">
                                        <svg class="w-3 h-3 text-gray-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 9l1-5h16l1 5M3 9h18M3 9v11h18V9M9 20v-6h6v6"/></svg>
                                        {{ $sale->shop?->name ?? '-' }}
                                    </span>
                                </td>

                                <td class="px-4 py-3">
                                    <span class="font-medium text-gray-800">{{ $sale->customer?->full_name ?? 'N/A' }}</span><br>
                                    <span class="text-xs text-gray-500 block max-w-48 whitespace-normal break-words">{{ $sale->customer?->address ?: '-' }}</span>
                                    <span class="text-xs text-gray-400">{{ $sale->created_at->format('d M Y') }}</span>
                                </td>

                                {{-- <td class="px-4 py-3 text-xs text-gray-600">
                                    @foreach ($sale->items->take(2) as $item)
                                        <div>
                                            {{ $item->product->product_name }} <span class="text-gray-400">({{ $item->qty }})</span>
                                            <span class="block text-[11px] text-gray-400">
                                                @if(auth()->user()->hasRole('Super Admin') || auth()->user()->is_admin)P: {{ number_format($item->cost_price ?? $item->product?->purchase_price ?? 0, 2) }}@endif
                                                | S: {{ number_format($item->price_on_sale, 2) }}
                                            </span>
                                        </div>
                                    @endforeach
                                </td> --}}

                                {{-- Grand total / paid / due together --}}
                                <td class="px-4 py-3">
                                    <div class="ml-auto w-max min-w-[9.5rem] space-y-0.5 text-xs">
                                        <div class="flex items-center justify-between gap-4">
                                            <span class="text-gray-400">Total</span>
                                            <span class="font-semibold text-blue-700 tabular-nums">{{ number_format($sale->grand_total, 2) }}</span>
                                        </div>
                                        <div class="flex items-center justify-between gap-4">
                                            <span class="text-gray-400">Paid</span>
                                            <span class="text-emerald-600 tabular-nums">{{ number_format($sale->paid, 2) }}</span>
                                        </div>
                                        <div class="flex items-center justify-between gap-4 pt-0.5 border-t border-dashed border-gray-200">
                                            <span class="text-gray-400">Due</span>
                                            <span @class([
                                                'tabular-nums',
                                                'font-semibold text-red-600' => (float) $sale->due > 0,
                                                'text-gray-400' => (float) $sale->due <= 0,
                                            ])>{{ number_format($sale->due, 2) }}</span>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3 text-right text-indigo-600 tabular-nums">
                                    {{ number_format($sale->add_money, 2) }}
                                </td>

                                <td class="px-4 py-3 text-right text-orange-600 tabular-nums">
                                    ৳{{ number_format($sale->return_amount, 2) }}
                                </td>

                                <td class="px-4 py-3">
                                    <div class="flex flex-col gap-0.5 text-xs">
                                        @if ($sale->bell_no)
                                            <span class="w-fit px-1.5 py-0.5 rounded-md bg-amber-50 border border-amber-100 text-amber-700 font-mono" title="Bell No">Bell No:
                                                {{ $sale->bell_no }}</span>
                                        @endif
                                        @if (!$sale->bell_no)
                                            <span class="text-gray-300">N/A</span>
                                        @endif
                                    </div>
                                </td>

                                <td class="px-4 py-3">
                                    <div class="flex flex-col gap-1 text-xs">
                                        <span @class([
                                            'w-fit px-2 py-0.5 rounded-full font-medium',
                                            'bg-green-50 text-green-700' => $sale->payment_status === 'paid',
                                            'bg-amber-50 text-amber-700' => $sale->payment_status === 'partial',
                                            'bg-red-50 text-red-700' => $sale->payment_status === 'due',
                                        ])>{{ ucfirst($sale->payment_status) }}</span>
                                        <span class="text-gray-600">{{ $sale->payment_method ?? 'N/A' }}</span>
                                        @if ($sale->payment_method === 'Bank' && $sale->bank)
                                            <span class="text-blue-700">Bank: {{ $sale->bank }}</span>
                                        @endif
                                        @if ($sale->payment_method === 'Bank' && $sale->bank_details)
                                            <span class="text-gray-500 break-words">Details: {{ $sale->bank_details }}</span>
                                        @endif
                                    </div>
                                </td>

                                <td class="px-4 py-3">
                                    <span @class([
                                        'px-2 py-0.5 rounded-full text-xs font-medium whitespace-nowrap',
                                        'bg-green-50 text-green-700' => $sale->status === 'success',
                                        'bg-orange-50 text-orange-700' => $sale->status === 'returned',
                                        'bg-gray-100 text-gray-600' => blank($sale->status),
                                    ])>{{ $saleStatusLabel($sale) }}</span>
                                </td>

                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <a href="{{ route('sales.show', $sale) }}"
                                           title="View sale"
                                           class="h-8 w-8 inline-flex items-center justify-center text-gray-600 bg-white border border-gray-200 rounded-lg shadow-sm hover:bg-gray-50 hover:text-indigo-600">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
                                                <circle cx="12" cy="12" r="3"/>
                                            </svg>
                                        </a>
                                        <details class="relative inline-block text-left">
                                        <summary class="list-none cursor-pointer h-8 px-3 inline-flex items-center gap-1.5 text-xs font-medium text-gray-600 bg-white border border-gray-200 rounded-lg shadow-sm hover:bg-gray-50">
                                            Actions
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                                <path d="m6 9 6 6 6-6"/>
                                            </svg>
                                        </summary>

                                        <div class="absolute right-0 mt-2 w-44 bg-white border border-gray-200 rounded-xl shadow-lg z-50 overflow-hidden">
                                            @if($phone)
                                                <a href="https://wa.me/{{ $phone }}?text={{ $waMessage }}" target="_blank"
                                                   class="flex items-center gap-2 px-3 py-2 text-xs text-green-700 hover:bg-green-50">
                                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 32 32">
                                                        <path d="M16.04 3C9.41 3 4.02 8.39 4.02 15.02c0 2.12.56 4.19 1.62 6.01L4 29l8.18-1.61a12.02 12.02 0 0 0 3.86.64h.01c6.63 0 12.02-5.39 12.02-12.02C28.07 8.39 22.67 3 16.04 3zm0 22.84h-.01c-1.23 0-2.44-.22-3.58-.66l-.26-.1-4.86.96.98-4.73-.17-.28a9.84 9.84 0 0 1-1.51-5.22c0-5.42 4.41-9.83 9.84-9.83 2.63 0 5.1 1.03 6.96 2.89a9.77 9.77 0 0 1 2.88 6.95c0 5.42-4.41 9.83-9.84 9.83zm5.39-7.36c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.95 1.17-.18.2-.35.22-.65.07-.3-.15-1.25-.46-2.39-1.47-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.05 1.03-1.05 2.51s1.07 2.9 1.22 3.1c.15.2 2.11 3.22 5.11 4.52.71.31 1.27.49 1.7.63.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.41.25-.69.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35z"/>
                                                    </svg>
                                                    WhatsApp
                                                </a>
                                            @endif

                                            <a href="{{ route('sales.show', $sale) }}"
                                               class="flex items-center gap-2 px-3 py-2 text-xs text-gray-700 hover:bg-gray-50">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                                View
                                            </a>

                                            @canany(['manage sales', 'edit sales'])
                                                <a href="{{ route('sales.edit', $sale) }}"
                                                   class="flex items-center gap-2 px-3 py-2 text-xs text-blue-700 hover:bg-blue-50">
                                                    Edit
                                                </a>
                                            @endcanany

                                            <a href="{{ route('sales.invoice', $sale) }}" target="_blank"
                                               class="flex items-center gap-2 px-3 py-2 text-xs text-purple-700 hover:bg-purple-50">
                                                PDF Invoice
                                            </a>

                                            <a href="{{ route('sales.invoice', $sale) }}?print=1" target="_blank"
                                               class="flex items-center gap-2 px-3 py-2 text-xs text-gray-700 hover:bg-gray-50">
                                                Print
                                            </a>

                                            @canany(['manage sales', 'delete sales'])
                                                <form method="POST" action="{{ route('sales.destroy', $sale) }}"
                                                      onsubmit="return confirm('Delete sale?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="w-full text-left px-3 py-2 text-xs text-red-700 hover:bg-red-50">
                                                        Delete
                                                    </button>
                                                </form>
                                            @endcanany
                                        </div>
                                        </details>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="15" class="px-5 py-20 text-center text-gray-400">
                                    No sales found.
                                    @canany(['manage sales', 'create sales'])
                                        <a href="{{ route('sales.create') }}"
                                            class="text-indigo-600 hover:underline">Create first sale</a>
                                    @endcanany
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($sales->hasPages())
                <div class="px-5 py-3 border-t border-gray-100 bg-gradient-to-r from-slate-50/70 to-white rounded-b-2xl">
                    {{ $sales->links() }}
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
