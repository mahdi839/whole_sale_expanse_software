@php
    $saleReturn = $saleReturn ?? null;
    $prefillSale = $sale ?? null;

    // New returns can take products from several sales of one customer (one
    // return is saved per sale). Editing keeps a return on its single sale.
    $multiSale = ! $saleReturn;

    $sectionClass  = 'bg-white border border-gray-200 rounded-xl overflow-visible';
    $headerClass   = 'flex flex-wrap sm:flex-nowrap items-center gap-2.5 px-4 sm:px-5 py-3 border-b border-gray-100 bg-gray-50/60';
    $bodyClass     = 'p-4 sm:p-5';
    $labelClass    = 'block text-xs font-medium text-gray-500 uppercase tracking-wide mb-1.5';
    $inputClass    = 'w-full h-10 sm:h-9 px-3 text-sm bg-gray-50 border border-gray-200 rounded-lg text-gray-800 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 transition';
    $inputErrClass = 'w-full h-10 sm:h-9 px-3 text-sm bg-red-50 border border-red-300 rounded-lg text-gray-800 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-red-400/20 focus:border-red-400 transition';

    $allSales = \App\Models\Sale::with(['customer', 'items.product'])->orderByDesc('id')->get();

    $saleLabel = function ($sale) {
        $label = $sale->reference;
        if ($sale->customer) {
            $label .= ' — '.$sale->customer->displayLabel();
        }
        if ($sale->created_at) {
            $label .= ' · '.$sale->created_at->format('d M Y');
        }

        return $label;
    };

    $selectedSaleId = old('sale_id', $saleReturn?->sale_id ?? $prefillSale?->id);
    $selectedSale = $selectedSaleId
        ? $allSales->firstWhere('id', (int) $selectedSaleId)
        : $prefillSale;

    if (old('items')) {
        $items = collect(old('items'))->map(function ($item) {
            return [
                'sale_id'        => $item['sale_id'] ?? '',
                'sale_item_id'   => $item['sale_item_id'] ?? '',
                'product_id'     => $item['product_id'] ?? '',
                'qty'            => $item['qty'] ?? 1,
                'price_on_sale'  => $item['price_on_sale'] ?? 0,
                'line_total'     => ((float) ($item['qty'] ?? 0)) * ((float) ($item['price_on_sale'] ?? 0)),
            ];
        })->values()->all();
    } elseif ($saleReturn) {
        $items = $saleReturn->items->map(function ($item) use ($saleReturn) {
            return [
                'sale_id'        => $saleReturn->sale_id,
                'sale_item_id'   => $item->sale_item_id,
                'product_id'     => $item->product_id,
                'qty'            => $item->qty,
                'price_on_sale'  => $item->price_on_sale,
                'line_total'     => $item->line_total,
            ];
        })->values()->all();
    } elseif ($selectedSale && $selectedSale->items->count()) {
        $items = $selectedSale->items->map(function ($item) {
            return [
                'sale_id'        => $item->sale_id,
                'sale_item_id'   => $item->id,
                'product_id'     => $item->product_id,
                'qty'            => $item->qty,
                'price_on_sale'  => $item->price_on_sale,
                'line_total'     => $item->line_total,
            ];
        })->values()->all();
    } else {
        $items = [[
            'sale_id'        => '',
            'sale_item_id'   => '',
            'product_id'     => '',
            'qty'            => 1,
            'price_on_sale'  => 0,
            'line_total'     => 0,
        ]];
    }

    $returnType = old('return_type', $saleReturn?->return_type ?? 'exchange');
    $returnStatus = old('return_status', $saleReturn?->return_status ?? 'pending');
    $discount = old('discount', $saleReturn?->discount ?? 0);

    $customersJson = $customers->map(function ($c) {
        return [
            'id' => $c->id,
            'name' => $c->full_name,
            'code' => $c->code,
            'phone' => $c->phone,
            'address' => $c->address,
            'label' => $c->displayLabel(),
        ];
    })->values();

    $salesJson = $allSales->map(function ($sale) use ($saleLabel) {
        return [
            'id' => $sale->id,
            'reference' => $sale->reference,
            'customer_id' => $sale->customer_id,
            'date' => optional($sale->created_at)->toDateString(),
            'label' => $saleLabel($sale),
            'items' => $sale->items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product?->product_name,
                    'sku' => $item->product?->sku,
                    'product_code' => $item->product?->product_code,
                    'qty' => (float) $item->qty,
                    'price_on_sale' => (float) $item->price_on_sale,
                    'line_total' => (float) $item->line_total,
                ];
            })->values(),
        ];
    })->values();

    $productsJson = $products->map(function ($product) {
        return [
            'id' => $product->id,
            'name' => $product->product_name,
            'sku' => $product->sku,
            'stock_qty' => (float) optional($product->stock)->stock_qty,
        ];
    })->values();

    // "Name [design code · product code]" so the dropdown can be searched by any of them.
    $productOptionLabel = function ($product) {
        $codes = collect([$product->sku, $product->product_code])->filter()->implode(' · ');

        return $product->product_name.($codes !== '' ? ' ['.$codes.']' : '');
    };
@endphp

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="xl:col-span-2 space-y-4">

        {{-- Sale / Customer --}}
        <div class="{{ $sectionClass }}">
            <div class="{{ $headerClass }}">
                <span class="flex items-center justify-center w-6 h-6 rounded-md bg-violet-50 text-violet-700 shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
                    </svg>
                </span>
                <span class="text-xs font-semibold text-gray-700 tracking-wide uppercase">Return Information</span>
            </div>

            <div class="{{ $bodyClass }}">
                <div class="mb-4 pb-4 border-b border-gray-100">
                    <div class="flex flex-col md:flex-row md:items-end gap-3">
                        <div class="md:flex-[1.4] md:min-w-0">
                            <label for="sale_filter_customer" class="{{ $labelClass }}">Customer</label>
                            <select id="sale_filter_customer" class="tom-select {{ $inputClass }}">
                                <option value="">All customers</option>
                                @foreach($customers as $customer)
                                    <option value="{{ $customer->id }}">{{ $customer->displayLabel() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="md:w-40 md:shrink-0">
                            <label for="sale_filter_date" class="{{ $labelClass }}">Sale Date</label>
                            <input type="date"
                                   id="sale_filter_date"
                                   class="{{ $inputClass }}">
                        </div>

                        <div class="md:flex-1 md:min-w-0">
                            <label for="sale_filter_design_code" class="{{ $labelClass }}">Design Code / Product</label>
                            <input type="text"
                                   id="sale_filter_design_code"
                                   placeholder="Design code, product code or name"
                                   autocomplete="off"
                                   list="sale_filter_design_code_options"
                                   class="{{ $inputClass }}">
                            <datalist id="sale_filter_design_code_options"></datalist>
                        </div>

                        <div class="md:w-28 md:shrink-0">
                            <button type="button"
                                    id="filter-original-sales"
                                    class="h-10 sm:h-9 w-full px-4 inline-flex items-center justify-center text-sm font-medium text-white bg-gray-800 rounded-lg hover:bg-gray-900 transition">
                                Filter
                            </button>
                        </div>
                    </div>
                    <p id="sale-filter-result" class="mt-2 text-xs text-gray-400">
                        Filter by customer, sale date, and design code / product code / product name together. Leave them empty and click Filter to show every sale.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="sale_id" class="{{ $labelClass }}">{{ $multiSale ? 'Add Products From Sale' : 'Original Sale' }}</label>
                        <select id="sale_id" name="sale_id"
                                class="tom-select {{ $errors->has('sale_id') ? $inputErrClass : $inputClass }}">
                            <option value="">— No linked sale —</option>
                            @foreach($allSales as $s)
                                <option value="{{ $s->id }}" {{ (string) $selectedSaleId === (string) $s->id ? 'selected' : '' }}>
                                    {{ $saleLabel($s) }}
                                </option>
                            @endforeach
                        </select>
                        @error('sale_id')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                        <p class="mt-1.5 text-xs text-gray-400">
                            @if($multiSale)
                                Pick a sale to add its products. Pick another sale of the same customer to add more. One return is saved for each sale.
                            @else
                                Linking a sale lets you return from original sale items.
                            @endif
                        </p>
                    </div>

                    <div>
                        <label for="customer_id" class="{{ $labelClass }}">Customer</label>
                        <select id="customer_id" name="customer_id"
                                class="{{ $errors->has('customer_id') ? $inputErrClass : $inputClass }}">
                            <option value="">— Walk-in / No customer —</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}"
                                    {{ (string) old('customer_id', $saleReturn?->customer_id ?? $prefillSale?->customer_id) === (string) $customer->id ? 'selected' : '' }}>
                                    {{ $customer->displayLabel() }}
                                </option>
                            @endforeach
                        </select>
                        @error('customer_id')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="entry_date" class="{{ $labelClass }}">Entry Date</label>
                        <input type="date"
                               id="entry_date"
                               name="entry_date"
                               value="{{ old('entry_date', optional($saleReturn?->entry_date)->toDateString() ?? now()->toDateString()) }}"
                               class="{{ $errors->has('entry_date') ? $inputErrClass : $inputClass }}">
                        @error('entry_date')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- Return Items --}}
        <div class="{{ $sectionClass }}">
            <div class="{{ $headerClass }}">
                <span class="flex items-center justify-center w-6 h-6 rounded-md bg-blue-50 text-blue-700 shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/>
                    </svg>
                </span>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between w-full gap-3">
                    <span class="text-xs font-semibold text-gray-700 tracking-wide uppercase">Return Items</span>

                    <button type="button"
                            id="add-return-item"
                            class="h-9 sm:h-8 px-3 inline-flex items-center justify-center gap-1.5 text-xs font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100 transition w-full sm:w-auto">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path d="M12 4v16m8-8H4"/>
                        </svg>
                        Add Item
                    </button>
                </div>
            </div>

            <div class="{{ $bodyClass }}">
                @error('items')
                    <p class="mb-3 text-xs text-red-500">{{ $message }}</p>
                @enderror

                <div id="return-items-wrapper" class="space-y-3">
                    @foreach($items as $index => $item)
                        <div class="return-item rounded-xl border border-gray-200 bg-gray-50/60 p-4" data-index="{{ $index }}">
                            <div class="grid grid-cols-1 xl:grid-cols-12 gap-3">
                                @if($multiSale)
                                    <div class="xl:col-span-2">
                                        <label class="{{ $labelClass }}">Sale</label>
                                        <select name="items[{{ $index }}][sale_id]"
                                                data-current="{{ $item['sale_id'] ?? '' }}"
                                                class="return-sale {{ $errors->has('items.'.$index.'.sale_id') ? $inputErrClass : $inputClass }}">
                                            <option value="">— No sale —</option>
                                            @if(! empty($item['sale_id']) && ($rowSale = $allSales->firstWhere('id', (int) $item['sale_id'])))
                                                <option value="{{ $rowSale->id }}" selected>{{ $rowSale->reference }}</option>
                                            @endif
                                        </select>
                                        @error('items.'.$index.'.sale_id')
                                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endif
                                <div class="xl:col-span-3">
                                    <label class="{{ $labelClass }}">Product</label>
                                    <select name="items[{{ $index }}][product_id]"
                                            class="return-product {{ $errors->has('items.'.$index.'.product_id') ? $inputErrClass : $inputClass }}">
                                        <option value="">— Select product —</option>
                                        @foreach($products as $product)
                                            <option value="{{ $product->id }}"
                                                    data-name="{{ $product->product_name }}"
                                                    data-sku="{{ $product->sku }}"
                                                    data-stock="{{ (float) optional($product->stock)->stock_qty }}"
                                                {{ (string) ($item['product_id'] ?? '') === (string) $product->id ? 'selected' : '' }}>
                                                {{ $productOptionLabel($product) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('items.'.$index.'.product_id')
                                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="xl:col-span-2">
                                    <label class="{{ $labelClass }}">Sale Item</label>
                                    <select name="items[{{ $index }}][sale_item_id]"
                                            class="return-sale-item {{ $errors->has('items.'.$index.'.sale_item_id') ? $inputErrClass : $inputClass }}">
                                        <option value="">— Optional —</option>
                                    </select>
                                    @error('items.'.$index.'.sale_item_id')
                                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="{{ $multiSale ? 'xl:col-span-1' : 'xl:col-span-2' }}">
                                    <label class="{{ $labelClass }}">Qty</label>
                                    <input type="number"
                                           step="0.01"
                                           min="0.01"
                                           name="items[{{ $index }}][qty]"
                                           value="{{ $item['qty'] }}"
                                           class="return-qty {{ $errors->has('items.'.$index.'.qty') ? $inputErrClass : $inputClass }}">
                                    @error('items.'.$index.'.qty')
                                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="xl:col-span-2">
                                    <label class="{{ $labelClass }}">Price</label>
                                    <input type="number"
                                           step="0.01"
                                           min="0"
                                           name="items[{{ $index }}][price_on_sale]"
                                           value="{{ $item['price_on_sale'] }}"
                                           class="return-price {{ $errors->has('items.'.$index.'.price_on_sale') ? $inputErrClass : $inputClass }}">
                                    @error('items.'.$index.'.price_on_sale')
                                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="{{ $multiSale ? 'xl:col-span-1' : 'xl:col-span-2' }}">
                                    <label class="{{ $labelClass }}">Total</label>
                                    <div class="h-10 sm:h-9 px-3 inline-flex items-center w-full text-sm bg-white border border-gray-200 rounded-lg text-gray-700">
                                        <span class="return-line-total">৳{{ number_format((float) ($item['line_total'] ?? 0), 2) }}</span>
                                    </div>
                                </div>

                                <div class="xl:col-span-1">
                                    <label class="{{ $labelClass }}">Action</label>
                                    <button type="button"
                                            class="remove-return-item h-10 sm:h-9 w-full inline-flex items-center justify-center text-sm font-medium text-red-700 bg-red-50 border border-red-200 rounded-lg hover:bg-red-100 transition">
                                        Remove
                                    </button>
                                </div>
                            </div>

                            <div class="mt-3 flex flex-wrap items-center gap-2 sm:gap-3 text-xs">
                                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-white border border-gray-200 text-gray-500 break-all">
                                    Design Code:
                                    <span class="return-sku text-gray-700 font-medium">—</span>
                                </span>

                                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-white border border-gray-200 text-gray-500">
                                    Stock:
                                    <span class="return-stock text-gray-700 font-medium">0</span>
                                </span>

                                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-white border border-gray-200 text-gray-500">
                                    Sold Qty:
                                    <span class="return-sold-qty text-gray-700 font-medium">—</span>
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Notes --}}
        <div class="{{ $sectionClass }}">
            <div class="{{ $headerClass }}">
                <span class="flex items-center justify-center w-6 h-6 rounded-md bg-gray-100 text-gray-500 shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </span>
                <span class="text-xs font-semibold text-gray-700 tracking-wide uppercase">Additional Details</span>
            </div>

            <div class="{{ $bodyClass }}">
                <div>
                    <label for="note" class="{{ $labelClass }}">Note</label>
                    <textarea id="note" name="note" rows="3"
                              placeholder="Any additional notes..."
                              class="w-full px-3 py-2 text-sm bg-gray-50 border border-gray-200 rounded-lg resize-none text-gray-800 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 transition">{{ old('note', $saleReturn?->note) }}</textarea>
                    @error('note')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>
    </div>

    {{-- Summary --}}
    <div class="space-y-4">
        <div class="{{ $sectionClass }}">
            <div class="{{ $headerClass }}">
                <span class="flex items-center justify-center w-6 h-6 rounded-md bg-green-50 text-green-700 shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V6m0 12v-2"/>
                    </svg>
                </span>
                <span class="text-xs font-semibold text-gray-700 tracking-wide uppercase">Return Summary</span>
            </div>

            <div class="{{ $bodyClass }} space-y-4">
                <div>
                    <label for="discount" class="{{ $labelClass }}">Discount</label>
                    <input type="number"
                           id="discount"
                           name="discount"
                           min="0"
                           step="0.01"
                           value="{{ $discount }}"
                           class="{{ $errors->has('discount') ? $inputErrClass : $inputClass }}">
                    @error('discount')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="return_type" class="{{ $labelClass }}">Return Type</label>
                    <select id="return_type" name="return_type"
                            class="{{ $errors->has('return_type') ? $inputErrClass : $inputClass }}">
                        @foreach(['exchange' => 'Exchange', 'credit' => 'Credit'] as $value => $label)
                            <option value="{{ $value }}" {{ $returnType === $value ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                    @error('return_type')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="return_status" class="{{ $labelClass }}">Return Status</label>
                    <select id="return_status" name="return_status"
                            class="{{ $errors->has('return_status') ? $inputErrClass : $inputClass }}">
                        @foreach(['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
                            <option value="{{ $value }}" {{ $returnStatus === $value ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                    @error('return_status')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="payment_method" class="{{ $labelClass }}">Payment Method</label>
                    <select id="payment_method" name="payment_method"
                            class="{{ $errors->has('payment_method') ? $inputErrClass : $inputClass }}">
                        <option value="">— Select —</option>
                        @foreach(['Cash','Bank','Bkash','Nagad','Card'] as $method)
                            <option value="{{ $method }}"
                                {{ old('payment_method', $saleReturn?->payment_method) === $method ? 'selected' : '' }}>
                                {{ $method }}
                            </option>
                        @endforeach
                    </select>
                    @error('payment_method')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="cash_memo" class="{{ $labelClass }}">Cash Memo</label>
                    <input type="text"
                           id="cash_memo"
                           name="cash_memo"
                           value="{{ old('cash_memo', $saleReturn?->cash_memo) }}"
                           placeholder="Memo number"
                           class="{{ $errors->has('cash_memo') ? $inputErrClass : $inputClass }}">
                    @error('cash_memo')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-2 pt-2">
                    <div class="flex items-center justify-between gap-3 bg-gray-50 border border-gray-200 rounded-lg px-4 py-3">
                        <span class="text-xs font-medium text-gray-400 uppercase tracking-wide">Subtotal</span>
                        <span id="return-subtotal-display" class="text-base font-semibold text-gray-800 text-right break-words">৳0.00</span>
                    </div>

                    <div class="flex items-center justify-between gap-3 bg-red-50 border border-red-200 rounded-lg px-4 py-3">
                        <span class="text-xs font-medium text-gray-400 uppercase tracking-wide">Return Amount</span>
                        <span id="return-amount-display" class="text-base font-semibold text-red-600 text-right break-words">৳0.00</span>
                    </div>
                </div>

                @if($multiSale)
                    <div id="return-split-note" class="hidden rounded-lg border border-blue-200 bg-blue-50 px-3 py-2.5 text-xs text-blue-700"></div>
                @endif

                <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-amber-700">
                    Pending returns do not affect stock or customer balances. Approved returns apply inventory and financial changes.
                </div>
            </div>
        </div>
    </div>
</div>

<template id="return-item-template">
    <div class="return-item rounded-xl border border-gray-200 bg-gray-50/60 p-4" data-index="__INDEX__">
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-3">
            @if($multiSale)
                <div class="xl:col-span-2">
                    <label class="{{ $labelClass }}">Sale</label>
                    <select name="items[__INDEX__][sale_id]" class="return-sale {{ $inputClass }}">
                        <option value="">— No sale —</option>
                    </select>
                </div>
            @endif
            <div class="{{ $multiSale ? 'xl:col-span-3' : 'xl:col-span-4' }}">
                <label class="{{ $labelClass }}">Product</label>
                <select name="items[__INDEX__][product_id]" class="return-product {{ $inputClass }}">
                    <option value="">— Select product —</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}"
                                data-name="{{ $product->product_name }}"
                                data-sku="{{ $product->sku }}"
                                data-stock="{{ (float) optional($product->stock)->stock_qty }}">
                            {{ $productOptionLabel($product) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="xl:col-span-2">
                <label class="{{ $labelClass }}">Sale Item</label>
                <select name="items[__INDEX__][sale_item_id]" class="return-sale-item {{ $inputClass }}">
                    <option value="">— Optional —</option>
                </select>
            </div>

            <div class="{{ $multiSale ? 'xl:col-span-1' : 'xl:col-span-2' }}">
                <label class="{{ $labelClass }}">Qty</label>
                <input type="number" step="0.01" min="0.01" name="items[__INDEX__][qty]" value="1" class="return-qty {{ $inputClass }}">
            </div>

            <div class="xl:col-span-2">
                <label class="{{ $labelClass }}">Price</label>
                <input type="number" step="0.01" min="0" name="items[__INDEX__][price_on_sale]" value="0" class="return-price {{ $inputClass }}">
            </div>

            <div class="xl:col-span-1">
                <label class="{{ $labelClass }}">Total</label>
                <div class="h-10 sm:h-9 px-3 inline-flex items-center w-full text-sm bg-white border border-gray-200 rounded-lg text-gray-700">
                    <span class="return-line-total">৳0.00</span>
                </div>
            </div>

            <div class="xl:col-span-1">
                <label class="{{ $labelClass }}">Action</label>
                <button type="button"
                        class="remove-return-item h-10 sm:h-9 w-full inline-flex items-center justify-center text-sm font-medium text-red-700 bg-red-50 border border-red-200 rounded-lg hover:bg-red-100 transition">
                    Remove
                </button>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2 sm:gap-3 text-xs">
            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-white border border-gray-200 text-gray-500 break-all">
                Design Code:
                <span class="return-sku text-gray-700 font-medium">—</span>
            </span>

            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-white border border-gray-200 text-gray-500">
                Stock:
                <span class="return-stock text-gray-700 font-medium">0</span>
            </span>

            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-white border border-gray-200 text-gray-500">
                Sold Qty:
                <span class="return-sold-qty text-gray-700 font-medium">—</span>
            </span>
        </div>
    </div>
</template>

@push('scripts')
<script>
    const returnSales = @json($salesJson);
    const returnProducts = @json($productsJson);
    const returnCustomers = @json($customersJson);
    // New return: every row has its own sale, so one return can cover several sales.
    const MULTI_SALE = @json($multiSale);

    function fmtMoney(value) {
        const num = parseFloat(value || 0);
        return '৳' + num.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function getSelectedSale() {
        const saleId = document.getElementById('sale_id')?.value;
        if (!saleId) return null;
        return returnSales.find(s => String(s.id) === String(saleId)) || null;
    }

    function findSale(saleId) {
        if (!saleId) return null;
        return returnSales.find(s => String(s.id) === String(saleId)) || null;
    }

    // The sale a row returns from: its own Sale field on a new return,
    // otherwise the single Original Sale.
    function getRowSale(itemRow) {
        if (!MULTI_SALE) return getSelectedSale();
        const select = itemRow.querySelector('.return-sale');
        return findSale(select?.value || select?.getAttribute('data-current'));
    }

    function currentCustomerId() {
        const select = document.getElementById('customer_id');
        if (!select) return '';
        return select.tomselect ? String(select.tomselect.getValue() || '') : String(select.value || '');
    }

    function rowSaleLabel(sale) {
        return sale.date ? `${sale.reference} · ${sale.date}` : sale.reference;
    }

    // Sale choices for a row: the chosen customer's sales (plus the row's own sale).
    function fillRowSaleOptions(itemRow) {
        if (!MULTI_SALE) return;

        const select = itemRow.querySelector('.return-sale');
        if (!select) return;

        const current = String(select.getAttribute('data-current') || select.value || '');
        const customerId = currentCustomerId();
        const sales = customerId
            ? returnSales.filter(sale => String(sale.customer_id || '') === customerId)
            : [];
        const currentSale = findSale(current);

        if (currentSale && !sales.some(sale => String(sale.id) === current)) {
            sales.unshift(currentSale);
        }

        select.innerHTML = '<option value="">— No sale —</option>';
        sales.forEach(sale => {
            const option = document.createElement('option');
            option.value = sale.id;
            option.textContent = rowSaleLabel(sale);
            select.appendChild(option);
        });

        select.value = currentSale ? current : '';
        select.removeAttribute('data-current');
    }

    function refreshAllRowSales() {
        if (!MULTI_SALE) return;
        document.querySelectorAll('.return-item').forEach(row => {
            fillRowSaleOptions(row);
            fillSaleItemOptions(row);
        });
        updateSummary();
    }

    // Shows how many returns will be saved when rows come from several sales.
    function updateSplitNote() {
        const note = document.getElementById('return-split-note');
        if (!note) return;

        const sales = new Set();
        document.querySelectorAll('.return-item').forEach(row => {
            const select = row.querySelector('.return-sale');
            sales.add(String(select?.value || ''));
        });

        if (sales.size > 1) {
            const refs = Array.from(sales).map(id => findSale(id)?.reference || 'No sale');
            note.textContent = `These products come from ${sales.size} sales (${refs.join(', ')}). ${sales.size} returns will be saved, one for each sale. The discount is shared between them.`;
            note.classList.remove('hidden');
        } else {
            note.textContent = '';
            note.classList.add('hidden');
        }
    }

    // Adds a sale's products as rows (skipping ones already listed) on a new return.
    function addSaleItemsAsRows(sale) {
        const wrapper = document.getElementById('return-items-wrapper');
        if (!wrapper || !sale || !sale.items.length) return;

        const rows = Array.from(wrapper.querySelectorAll('.return-item'));
        const listed = new Set(rows.map(row => String(row.querySelector('.return-sale-item')?.value || '')).filter(Boolean));

        rows.forEach(row => {
            const isBlank = !row.querySelector('.return-product')?.value
                && !row.querySelector('.return-sale-item')?.value;
            if (isBlank) {
                destroyRowWidgets(row);
                row.remove();
            }
        });

        sale.items.forEach(item => {
            if (listed.has(String(item.id))) return;
            addReturnItemRow({
                sale_id: sale.id,
                sale_item_id: item.id,
                product_id: item.product_id,
                qty: item.qty,
                price_on_sale: item.price_on_sale,
            });
        });

        if (!wrapper.querySelectorAll('.return-item').length) {
            addReturnItemRow();
        }

        reindexRows();
        updateSummary();
    }

    // Keeps items[n] names in order after rows are removed, so no two rows share a number.
    function reindexRows() {
        document.querySelectorAll('#return-items-wrapper .return-item').forEach((row, index) => {
            row.dataset.index = index;
            row.querySelectorAll('[name]').forEach(field => {
                if (!field.name.startsWith('items[')) return;
                field.name = field.name.replace(/^items\[\d+\]/, `items[${index}]`);
            });
        });
    }

    function getProduct(productId) {
        return returnProducts.find(p => String(p.id) === String(productId)) || null;
    }

    function initReturnProductSelect(select) {
        if (!select || select.tomselect || select.dataset.noTomSelect === '1' || !window.TomSelect) {
            return;
        }

        new TomSelect(select, {
            create: false,
            allowEmptyOption: true,
            maxOptions: 500,
            dropdownParent: 'body',
            plugins: [],
            render: {
                no_results: () => '<div class="no-results">No results found</div>',
            },
        });
    }

    function setSelectValue(select, value, silent = false) {
        if (!select) return;

        const next = value === null || value === undefined ? '' : String(value);

        if (select.tomselect) {
            select.tomselect.setValue(next, silent);
            return;
        }

        select.value = next;
    }

    function destroyRowWidgets(itemRow) {
        itemRow.querySelectorAll('select').forEach((select) => {
            if (select.tomselect) {
                select.tomselect.destroy();
            }
        });
    }

    function replaceSaleOptions(sales) {
        const saleSelect = document.getElementById('sale_id');
        if (!saleSelect) return;

        const options = [{ value: '', text: '— No linked sale —' }].concat(
            sales.map((sale) => ({
                value: String(sale.id),
                text: sale.label || sale.reference,
            }))
        );

        if (saleSelect.tomselect) {
            const ts = saleSelect.tomselect;
            ts.clear(true);
            ts.clearOptions();
            ts.addOptions(options);
            ts.refreshOptions(false);
            return;
        }

        saleSelect.innerHTML = '';
        options.forEach((option) => {
            const el = document.createElement('option');
            el.value = option.value;
            el.textContent = option.text;
            saleSelect.appendChild(el);
        });
    }

    // Matches design code (sku), product code or product name.
    function saleMatchesQuery(sale, query) {
        if (!query) return true;

        return (sale.items || []).some((item) => [item.sku, item.product_code, item.product_name]
            .some((value) => String(value || '').toLowerCase().includes(query)));
    }

    function filterCustomerValue() {
        const select = document.getElementById('sale_filter_customer');
        return select?.tomselect
            ? String(select.tomselect.getValue() || '')
            : String(select?.value || '');
    }

    // Narrow the customer filter to customers found in sales matching the date + code filters.
    // Returns the customer id that stays selected ('' when the old one no longer fits).
    function narrowFilterCustomers(matchedSales, isNarrowed) {
        const select = document.getElementById('sale_filter_customer');
        if (!select) return '';

        const allowed = isNarrowed
            ? new Set(matchedSales.map((sale) => String(sale.customer_id || '')).filter(Boolean))
            : null;
        const options = [{ value: '', text: 'All customers' }].concat(
            returnCustomers
                .filter((customer) => !allowed || allowed.has(String(customer.id)))
                .map((customer) => ({ value: String(customer.id), text: customer.label }))
        );
        const current = filterCustomerValue();
        const keep = current && options.some((option) => option.value === current) ? current : '';

        if (select.tomselect) {
            const ts = select.tomselect;
            ts.clear(true);
            ts.clearOptions();
            ts.addOptions(options);
            ts.refreshOptions(false);
            if (keep) ts.setValue(keep, true);
        } else {
            select.innerHTML = '';
            options.forEach((option) => {
                const el = document.createElement('option');
                el.value = option.value;
                el.textContent = option.text;
                select.appendChild(el);
            });
            select.value = keep;
        }

        return keep;
    }

    // Design-code suggestions, limited to products in sales of the chosen customer / date.
    function updateCodeSuggestions() {
        const list = document.getElementById('sale_filter_design_code_options');
        if (!list) return;

        const customerId = filterCustomerValue();
        const date = document.getElementById('sale_filter_date')?.value || '';
        const seen = new Set();

        list.innerHTML = '';
        returnSales.forEach((sale) => {
            if (customerId && String(sale.customer_id || '') !== customerId) return;
            if (date && sale.date !== date) return;

            (sale.items || []).forEach((item) => {
                if (seen.has(item.product_id)) return;
                seen.add(item.product_id);

                const option = document.createElement('option');
                option.value = item.sku || item.product_code || item.product_name || '';
                option.label = [item.product_name, item.product_code].filter(Boolean).join(' · ');
                list.appendChild(option);
            });
        });
    }

    function applySaleFilter() {
        const date = document.getElementById('sale_filter_date')?.value || '';
        const code = (document.getElementById('sale_filter_design_code')?.value || '').trim().toLowerCase();
        const resultEl = document.getElementById('sale-filter-result');
        const saleSelect = document.getElementById('sale_id');

        const dateAndCodeMatched = returnSales.filter((sale) => (!date || sale.date === date) && saleMatchesQuery(sale, code));
        const customerId = narrowFilterCustomers(dateAndCodeMatched, Boolean(date || code));
        const hasFilter = Boolean(customerId || date || code);
        const matched = dateAndCodeMatched.filter((sale) => !customerId || String(sale.customer_id || '') === customerId);
        updateCodeSuggestions();

        const previous = saleSelect?.tomselect
            ? String(saleSelect.tomselect.getValue() || '')
            : String(saleSelect?.value || '');
        const previousStillMatches = matched.some((sale) => String(sale.id) === previous);
        const next = previousStillMatches
            ? previous
            : (matched.length === 1 ? String(matched[0].id) : '');

        replaceSaleOptions(matched);

        if (saleSelect?.tomselect) {
            if (next && next !== previous) {
                saleSelect.tomselect.setValue(next);
            } else if (next) {
                saleSelect.tomselect.setValue(next, true);
            } else if (previous) {
                saleSelect.tomselect.clear(true);
                saleSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        } else if (saleSelect) {
            saleSelect.value = next;
            if (next !== previous) {
                saleSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        if (!resultEl) return;

        if (!hasFilter) {
            resultEl.textContent = `Showing all sales (${returnSales.length}).`;
            resultEl.className = 'mt-2 text-xs text-gray-400';
        } else if (matched.length === 0) {
            resultEl.textContent = 'No sales found for the selected filters.';
            resultEl.className = 'mt-2 text-xs text-amber-600';
        } else if (matched.length === 1) {
            resultEl.textContent = '1 sale found and selected.';
            resultEl.className = 'mt-2 text-xs text-green-600';
        } else {
            const customerCount = new Set(matched.map((sale) => String(sale.customer_id || 'walk-in'))).size;
            resultEl.textContent = `${matched.length} sales found for ${customerCount} customer${customerCount === 1 ? '' : 's'}. ` + (MULTI_SALE
                ? 'Pick a sale to add its products; pick another to add more.'
                : 'Choose one from Original Sale.');
            resultEl.className = 'mt-2 text-xs text-gray-500';
        }
    }

    function fillSaleItemOptions(itemRow) {
        const saleItemSelect = itemRow.querySelector('.return-sale-item');
        const productSelect = itemRow.querySelector('.return-product');
        const soldQtyEl = itemRow.querySelector('.return-sold-qty');

        if (!saleItemSelect || !productSelect) return;

        const selectedSale = getRowSale(itemRow);
        const selectedProductId = productSelect.value;
        const currentValue = saleItemSelect.getAttribute('data-current') || saleItemSelect.value || '';

        saleItemSelect.innerHTML = '<option value="">— Optional —</option>';
        soldQtyEl.textContent = '—';

        if (!selectedSale || !selectedSale.items) {
            return;
        }

        const matchedItems = selectedSale.items.filter(item => {
            if (!selectedProductId) return true;
            return String(item.product_id) === String(selectedProductId);
        });

        matchedItems.forEach(item => {
            const option = document.createElement('option');
            option.value = item.id;
            option.textContent = `${item.product_name || 'Product'} · Sold ${item.qty} @ ${item.price_on_sale}`;
            option.dataset.qty = item.qty;
            option.dataset.price = item.price_on_sale;
            option.dataset.productId = item.product_id;
            saleItemSelect.appendChild(option);
        });

        if (currentValue) {
            saleItemSelect.value = currentValue;
        }

        const selectedOption = saleItemSelect.options[saleItemSelect.selectedIndex];
        if (selectedOption && selectedOption.value) {
            soldQtyEl.textContent = selectedOption.dataset.qty || '—';
        }
    }

    function updateItemMeta(itemRow) {
        const productSelect = itemRow.querySelector('.return-product');
        const skuEl = itemRow.querySelector('.return-sku');
        const stockEl = itemRow.querySelector('.return-stock');

        const product = getProduct(productSelect?.value);

        skuEl.textContent = product?.sku || '—';
        stockEl.textContent = product?.stock_qty ?? 0;
    }

    function updateItemLine(itemRow) {
        const qtyInput = itemRow.querySelector('.return-qty');
        const priceInput = itemRow.querySelector('.return-price');
        const totalEl = itemRow.querySelector('.return-line-total');

        const qty = parseFloat(qtyInput?.value || 0);
        const price = parseFloat(priceInput?.value || 0);
        const lineTotal = qty * price;

        totalEl.textContent = fmtMoney(lineTotal);
    }

    function updateSummary() {
        let subtotal = 0;

        document.querySelectorAll('.return-item').forEach(row => {
            const qty = parseFloat(row.querySelector('.return-qty')?.value || 0);
            const price = parseFloat(row.querySelector('.return-price')?.value || 0);
            subtotal += qty * price;
        });

        const discount = parseFloat(document.getElementById('discount')?.value || 0);
        const returnAmount = Math.max(0, subtotal - discount);

        document.getElementById('return-subtotal-display').textContent = fmtMoney(subtotal);
        document.getElementById('return-amount-display').textContent = fmtMoney(returnAmount);
        updateSplitNote();
    }

    function updateRowFromSaleItem(itemRow) {
        const saleItemSelect = itemRow.querySelector('.return-sale-item');
        const productSelect = itemRow.querySelector('.return-product');
        const qtyInput = itemRow.querySelector('.return-qty');
        const priceInput = itemRow.querySelector('.return-price');
        const soldQtyEl = itemRow.querySelector('.return-sold-qty');

        const option = saleItemSelect.options[saleItemSelect.selectedIndex];

        if (option && option.value) {
            if (option.dataset.productId) {
                setSelectValue(productSelect, option.dataset.productId, true);
            }

            if (option.dataset.qty && (!qtyInput.value || parseFloat(qtyInput.value) <= 0)) {
                qtyInput.value = option.dataset.qty;
            }

            if (option.dataset.price) {
                priceInput.value = option.dataset.price;
            }

            soldQtyEl.textContent = option.dataset.qty || '—';
        } else {
            soldQtyEl.textContent = '—';
        }

        updateItemMeta(itemRow);
        updateItemLine(itemRow);
        updateSummary();
    }

    function bindRowEvents(itemRow) {
        const productSelect = itemRow.querySelector('.return-product');
        const saleItemSelect = itemRow.querySelector('.return-sale-item');
        const qtyInput = itemRow.querySelector('.return-qty');
        const priceInput = itemRow.querySelector('.return-price');
        const removeBtn = itemRow.querySelector('.remove-return-item');
        const rowSaleSelect = itemRow.querySelector('.return-sale');

        initReturnProductSelect(productSelect);

        if (itemRow.dataset.bound === '1') {
            fillRowSaleOptions(itemRow);
            fillSaleItemOptions(itemRow);
            updateItemMeta(itemRow);
            updateItemLine(itemRow);
            return;
        }

        itemRow.dataset.bound = '1';

        rowSaleSelect?.addEventListener('change', () => {
            // A new sale means a new sale item: clear the old one.
            saleItemSelect.removeAttribute('data-current');
            saleItemSelect.value = '';
            fillSaleItemOptions(itemRow);
            itemRow.querySelector('.return-sold-qty').textContent = '—';
            updateSummary();
        });

        productSelect?.addEventListener('change', () => {
            fillSaleItemOptions(itemRow);
            updateItemMeta(itemRow);
            updateItemLine(itemRow);
            updateSummary();
        });

        saleItemSelect?.addEventListener('change', () => {
            updateRowFromSaleItem(itemRow);
        });

        qtyInput?.addEventListener('input', () => {
            updateItemLine(itemRow);
            updateSummary();
        });

        priceInput?.addEventListener('input', () => {
            updateItemLine(itemRow);
            updateSummary();
        });

        removeBtn?.addEventListener('click', () => {
            const rows = document.querySelectorAll('.return-item');
            if (rows.length <= 1) return;
            destroyRowWidgets(itemRow);
            itemRow.remove();
            reindexRows();
            updateSummary();
        });

        fillRowSaleOptions(itemRow);
        fillSaleItemOptions(itemRow);
        updateItemMeta(itemRow);
        updateItemLine(itemRow);
    }

    function addReturnItemRow(data = {}) {
        const wrapper = document.getElementById('return-items-wrapper');
        const template = document.getElementById('return-item-template').innerHTML;
        const index = wrapper.querySelectorAll('.return-item').length;

        if (MULTI_SALE && !('sale_id' in data)) {
            // A row added by hand starts on the sale picked above (it can be changed).
            data.sale_id = getSelectedSale()?.id || '';
        }

        const html = template.replaceAll('__INDEX__', index);
        wrapper.insertAdjacentHTML('beforeend', html);

        const itemRow = wrapper.lastElementChild;

        if (data.product_id) {
            itemRow.querySelector('.return-product').value = data.product_id;
        }

        if (data.qty) {
            itemRow.querySelector('.return-qty').value = data.qty;
        }

        if (data.price_on_sale) {
            itemRow.querySelector('.return-price').value = data.price_on_sale;
        }

        if (data.sale_item_id) {
            itemRow.querySelector('.return-sale-item').setAttribute('data-current', data.sale_item_id);
        }

        if (MULTI_SALE && data.sale_id) {
            itemRow.querySelector('.return-sale')?.setAttribute('data-current', data.sale_id);
        }

        bindRowEvents(itemRow);
        updateSummary();
    }

    function rebuildRowsFromSelectedSale() {
        const wrapper = document.getElementById('return-items-wrapper');
        const selectedSale = getSelectedSale();

        if (!wrapper) return;

        const currentRows = Array.from(wrapper.querySelectorAll('.return-item'));
        const hasOldInput = {{ old('items') ? 'true' : 'false' }};
        const isEditPage = {{ $saleReturn ? 'true' : 'false' }};

        if (hasOldInput || isEditPage) {
            currentRows.forEach(bindRowEvents);
            updateSummary();
            return;
        }

        currentRows.forEach(destroyRowWidgets);
        wrapper.innerHTML = '';

        if (selectedSale && selectedSale.items.length) {
            selectedSale.items.forEach(item => {
                addReturnItemRow({
                    sale_item_id: item.id,
                    product_id: item.product_id,
                    qty: item.qty,
                    price_on_sale: item.price_on_sale,
                });
            });
        } else {
            addReturnItemRow();
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const saleSelect = document.getElementById('sale_id');
        const customerSelect = document.getElementById('customer_id');
        const discountInput = document.getElementById('discount');
        const addBtn = document.getElementById('add-return-item');

        document.querySelectorAll('.return-item').forEach(bindRowEvents);
        updateSummary();

        document.getElementById('filter-original-sales')?.addEventListener('click', applySaleFilter);

        updateCodeSuggestions();
        ['sale_filter_customer', 'sale_filter_date'].forEach((id) => {
            document.getElementById(id)?.addEventListener('change', updateCodeSuggestions);
        });

        ['sale_filter_date', 'sale_filter_design_code'].forEach((id) => {
            document.getElementById(id)?.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                applySaleFilter();
            });
        });

        saleSelect?.addEventListener('change', () => {
            const sale = getSelectedSale();

            if (sale && sale.customer_id && customerSelect) {
                if (customerSelect.tomselect) {
                    customerSelect.tomselect.setValue(String(sale.customer_id), true);
                } else {
                    customerSelect.value = sale.customer_id;
                }
            }

            if (MULTI_SALE) {
                refreshAllRowSales();
                addSaleItemsAsRows(sale);
                return;
            }

            rebuildRowsFromSelectedSale();
        });

        customerSelect?.addEventListener('change', refreshAllRowSales);

        discountInput?.addEventListener('input', updateSummary);

        addBtn?.addEventListener('click', () => {
            addReturnItemRow();
        });

        if (!document.querySelectorAll('.return-item').length) {
            addReturnItemRow();
        }
    });
</script>
@endpush
