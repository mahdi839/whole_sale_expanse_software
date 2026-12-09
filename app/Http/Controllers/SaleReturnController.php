<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Stock;
use App\Services\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\ValidationException;

class SaleReturnController extends Controller
{
    public function index(Request $request)
    {
        $today = now()->toDateString();
        $filters = [
            'search'        => $request->input('search'),
            'return_status' => $request->input('return_status'),
            'return_type'   => $request->input('return_type'),
            'date'          => $request->input('date', $today),
        ];

        $returns = SaleReturn::query()
            ->with(['sale', 'customer', 'items.product'])
            ->when(! auth()->user()->canManageAllShops(), fn($q) => $q->whereHas('sale', fn($sale) => $sale->where('shop_id', auth()->user()->shop_id)))
            ->when($filters['return_status'], fn($q) => $q->where('return_status', $filters['return_status']))
            ->when($filters['return_type'], fn($q) => $q->where('return_type', $filters['return_type']))
            ->when($filters['date'], fn($q) => $q->whereDate('entry_date', $filters['date']))
            ->when($filters['search'], function ($q) use ($filters) {
                $s = $filters['search'];

                $q->where(function ($sub) use ($s) {
                    $sub->where('reference', 'like', "%{$s}%")
                        ->orWhere('cash_memo', 'like', "%{$s}%")
                        ->orWhereHas('customer', fn($c) => $c->where('full_name', 'like', "%{$s}%"))
                        ->orWhereHas('items.product', fn($p) => $p->where('product_name', 'like', "%{$s}%"));
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $totals = SaleReturn::query()
            ->when(! auth()->user()->canManageAllShops(), fn($q) => $q->whereHas('sale', fn($sale) => $sale->where('shop_id', auth()->user()->shop_id)))
            ->when($filters['return_status'], fn($q) => $q->where('return_status', $filters['return_status']))
            ->when($filters['return_type'], fn($q) => $q->where('return_type', $filters['return_type']))
            ->when($filters['date'], fn($q) => $q->whereDate('entry_date', $filters['date']))
            ->selectRaw('
            count(*)               as total_returns,
            sum(subtotal)          as total_subtotal,
            sum(return_amount)     as total_return_amount
        ')->first();
        
        return view('sale_returns.index', compact('returns', 'filters', 'totals'));
    }

    public function create(Request $request)
    {
        $nextReference = SaleReturn::generateReference();
        $customers     = Customer::orderBy('full_name')->get(['id', 'full_name', 'code', 'phone', 'address']);
        $products      = Product::with('stock')->orderBy('product_name')->get(['id', 'product_name', 'sku', 'product_code']);

        $sale = null;
        if ($request->filled('sale_id')) {
            $sale = Sale::with(['customer', 'items.product'])->find($request->sale_id);
            if ($sale) {
                $this->authorizeSaleShop($sale);
            }
        }

        return view('sale_returns.create', compact('nextReference', 'customers', 'products', 'sale'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateReturn($request);
        if (! empty($validated['sale_id'])) {
            $this->authorizeSaleShop(Sale::findOrFail($validated['sale_id']));
        }

        // Items can come from several sales of the customer. Each original sale
        // gets its own return record, so stock goes back to that sale's shop and
        // each sale's status, profit and history stay exactly as for one return.
        $groups = $this->returnItemGroups($request, $validated);

        $references = DB::transaction(function () use ($groups, $validated) {
            $discounts = $this->splitDiscount(
                (float) ($validated['discount'] ?? 0),
                $groups->map(fn ($group) => $group['subtotal'])->all()
            );
            $references = [];

            foreach ($groups->values() as $index => $group) {
                $reference = $index === 0
                    ? ($validated['reference'] ?? SaleReturn::generateReference())
                    : SaleReturn::generateReference();
                $subtotal = $group['subtotal'];
                $discount = $discounts[$index];
                $returnAmount = max(0, $subtotal - $discount);

                $saleReturn = SaleReturn::create([
                    'reference'      => $reference,
                    'sale_id'        => $group['sale_id'],
                    'customer_id'    => $validated['customer_id'] ?? null,
                    'entry_date'     => $validated['entry_date'],
                    'discount'       => $discount,
                    'subtotal'       => $subtotal,
                    'return_amount'  => $returnAmount,
                    'return_type'    => $validated['return_type'],
                    'return_status'  => $validated['return_status'],
                    'payment_method' => $validated['payment_method'] ?? null,
                    'cash_memo'      => $validated['cash_memo'] ?? null,
                    'note'           => $validated['note'] ?? null,
                ]);

                foreach ($group['items'] as $item) {
                    $product   = Product::findOrFail($item['product_id']);
                    $qty       = (float) $item['qty'];
                    $price     = (float) $item['price_on_sale'];
                    $lineTotal = $qty * $price;

                    SaleReturnItem::create([
                        'sale_return_id' => $saleReturn->id,
                        'sale_item_id'   => $item['sale_item_id'] ?? null,
                        'product_id'     => $product->id,
                        'qty'            => $qty,
                        'price_on_sale'  => $price,
                        'line_total'     => $lineTotal,
                    ]);
                }

                if ($saleReturn->return_status === 'approved') {
                    $this->applyReturnEffects($saleReturn->fresh('items'));
                }

                $references[] = $reference;
            }

            return $references;
        });

        $message = count($references) > 1
            ? count($references).' returns created, one per sale: '.implode(', ', $references).'.'
            : 'Return created successfully.';

        return redirect()->route('sale-returns.index')
            ->with('success', $message);
    }

    /**
     * Split the return items by the sale they came from.
     *
     * A row's sale is its own items[n][sale_id] (or the sale of its sale item).
     * Requests without per-row sales (the edit page, older forms) put every row
     * on the top "Original Sale", exactly as before.
     */
    private function returnItemGroups(Request $request, array $validated): Collection
    {
        $topSaleId = ! empty($validated['sale_id']) ? (int) $validated['sale_id'] : null;
        $rows = collect($request->input('items', []))->values();

        $saleItems = SaleItem::whereIn('id', $rows->pluck('sale_item_id')->filter()->map(fn ($id) => (int) $id)->all())
            ->get(['id', 'sale_id'])
            ->keyBy('id');

        $rows = $rows->map(function ($item, $index) use ($topSaleId, $saleItems) {
            if (! array_key_exists('sale_id', $item)) {
                $item['resolved_sale_id'] = $topSaleId;

                return $item;
            }

            $saleId = ! empty($item['sale_id']) ? (int) $item['sale_id'] : null;
            $saleItem = ! empty($item['sale_item_id']) ? $saleItems->get((int) $item['sale_item_id']) : null;

            if ($saleItem) {
                if ($saleId && (int) $saleItem->sale_id !== $saleId) {
                    throw ValidationException::withMessages([
                        "items.$index.sale_item_id" => 'This sale item is not from the sale chosen in this row.',
                    ]);
                }

                $saleId = (int) $saleItem->sale_id;
            }

            $item['resolved_sale_id'] = $saleId;

            return $item;
        });

        $groups = $rows->groupBy(fn ($item) => (string) ($item['resolved_sale_id'] ?? ''))
            ->map(fn ($items, $saleId) => [
                'sale_id'  => $saleId === '' ? null : (int) $saleId,
                'items'    => $items->values()->all(),
                'subtotal' => $items->sum(fn ($i) => (float) $i['qty'] * (float) $i['price_on_sale']),
            ])
            ->values();

        $sales = Sale::whereIn('id', $groups->pluck('sale_id')->filter()->all())->get()->keyBy('id');

        foreach ($sales as $sale) {
            $this->authorizeSaleShop($sale);
        }

        if ($groups->count() > 1) {
            $customerId = ! empty($validated['customer_id']) ? (int) $validated['customer_id'] : null;
            $saleCustomers = $sales->pluck('customer_id')->filter()->map(fn ($id) => (int) $id)->unique();

            if ($saleCustomers->count() > 1) {
                throw ValidationException::withMessages([
                    'items' => 'All sales in one return must belong to the same customer.',
                ]);
            }

            if ($customerId && $saleCustomers->isNotEmpty() && $saleCustomers->first() !== $customerId) {
                throw ValidationException::withMessages([
                    'customer_id' => 'The chosen sales belong to a different customer.',
                ]);
            }
        }

        return $groups;
    }

    /**
     * Share the return discount between the returns in proportion to their
     * subtotals; the last one takes the rounding remainder so the total matches.
     */
    private function splitDiscount(float $discount, array $subtotals): array
    {
        $count = count($subtotals);
        $total = array_sum($subtotals);

        if ($count <= 1 || $discount <= 0 || $total <= 0) {
            return array_replace(array_fill(0, $count, 0.0), [0 => $discount]);
        }

        $shares = [];
        $given = 0.0;

        foreach (array_values($subtotals) as $index => $subtotal) {
            $share = $index === $count - 1
                ? max(0, round($discount - $given, 2))
                : round($discount * $subtotal / $total, 2);
            $shares[] = $share;
            $given += $share;
        }

        return $shares;
    }

    public function show(SaleReturn $saleReturn)
    {
        $this->authorizeReturnShop($saleReturn);
        $saleReturn->load(['sale.shop', 'appliedSale', 'customer', 'items.product']);

        return view('sale_returns.show', compact('saleReturn'));
    }

    public function edit(SaleReturn $saleReturn)
    {
        $this->authorizeReturnShop($saleReturn);
        if ($blocked = $this->blockAppliedReturn($saleReturn)) {
            return $blocked;
        }
        $saleReturn->load(['items.product', 'items.saleItem', 'sale.items.product']);

        $customers = Customer::orderBy('full_name')->get(['id', 'full_name', 'code', 'phone', 'address']);
        $products  = Product::with('stock')->orderBy('product_name')->get(['id', 'product_name', 'sku', 'product_code']);

        return view('sale_returns.edit', compact('saleReturn', 'customers', 'products'));
    }

    public function update(Request $request, SaleReturn $saleReturn)
    {
        $this->authorizeReturnShop($saleReturn);
        if ($blocked = $this->blockAppliedReturn($saleReturn)) {
            return $blocked;
        }
        $validated = $this->validateReturn($request, $saleReturn->id);
        if (! empty($validated['sale_id'])) {
            $this->authorizeSaleShop(Sale::findOrFail($validated['sale_id']));
        }
        $oldStatus = $saleReturn->return_status;

        DB::transaction(function () use ($request, $saleReturn, $validated, $oldStatus) {
            if ($oldStatus === 'approved') {
                $this->reverseReturnEffects($saleReturn->load('items'));
            }

            $saleReturn->items()->delete();

            $itemsInput = $request->input('items', []);
            $subtotal   = collect($itemsInput)->sum(fn($i) => (float)$i['qty'] * (float)$i['price_on_sale']);
            $discount   = (float)($validated['discount'] ?? 0);
            $returnAmount = max(0, $subtotal - $discount);

            $saleReturn->update([
                'sale_id'        => $validated['sale_id'] ?? null,
                'customer_id'    => $validated['customer_id'] ?? null,
                'entry_date'     => $validated['entry_date'],
                'discount'       => $discount,
                'subtotal'       => $subtotal,
                'return_amount'  => $returnAmount,
                'return_type'    => $validated['return_type'],
                'return_status'  => $validated['return_status'],
                'payment_method' => $validated['payment_method'] ?? null,
                'cash_memo'      => $validated['cash_memo'] ?? null,
                'note'           => $validated['note'] ?? null,
            ]);

            foreach ($itemsInput as $item) {
                $product   = Product::findOrFail($item['product_id']);
                $qty       = (float) $item['qty'];
                $price     = (float) $item['price_on_sale'];
                $lineTotal = $qty * $price;

                SaleReturnItem::create([
                    'sale_return_id' => $saleReturn->id,
                    'sale_item_id'   => $item['sale_item_id'] ?? null,
                    'product_id'     => $product->id,
                    'qty'            => $qty,
                    'price_on_sale'  => $price,
                    'line_total'     => $lineTotal,
                ]);
            }

            if ($saleReturn->return_status === 'approved') {
                $this->applyReturnEffects($saleReturn->fresh('items'));
            } else {
                $this->syncSaleStatus($saleReturn);
            }
        });

        return redirect()->route('sale-returns.index')
            ->with('success', 'Return updated successfully.');
    }

    public function destroy(SaleReturn $saleReturn)
    {
        $this->authorizeReturnShop($saleReturn);
        if ($blocked = $this->blockAppliedReturn($saleReturn)) {
            return $blocked;
        }
        DB::transaction(function () use ($saleReturn) {
            $saleReturn->load('items');

            if ($saleReturn->return_status === 'approved') {
                $this->reverseReturnEffects($saleReturn);
            }

            $saleReturn->items()->delete();
            $saleReturn->delete();

            if ($saleReturn->sale_id) {
                $sale = Sale::find($saleReturn->sale_id);
                if ($sale) {
                    $hasApprovedReturns = SaleReturn::where('sale_id', $sale->id)
                        ->where('return_status', 'approved')
                        ->exists();

                    $sale->update([
                        'status' => $hasApprovedReturns ? 'returned' : 'success',
                    ]);
                }
            }
        });

        return redirect()->route('sale-returns.index')
            ->with('success', 'Return deleted successfully.');
    }

    public function approve(SaleReturn $saleReturn)
    {
        $this->authorizeReturnShop($saleReturn);
        if ($blocked = $this->blockAppliedReturn($saleReturn)) {
            return $blocked;
        }
        if ($saleReturn->return_status === 'approved') {
            return back()->with('error', 'Return is already approved.');
        }

        DB::transaction(function () use ($saleReturn) {
            $saleReturn->load('items');
            $saleReturn->update(['return_status' => 'approved']);
            $this->applyReturnEffects($saleReturn);
        });

        return back()->with('success', 'Return approved successfully.');
    }

    public function exportCsv(Request $request)
    {
        $fileName = 'sale-returns-' . now()->format('Y-m-d-H-i-s') . '.csv';

        $rows = SaleReturn::with(['sale', 'customer', 'items.product'])
            ->when(! auth()->user()->canManageAllShops(), fn($q) => $q->whereHas('sale', fn($sale) => $sale->where('shop_id', auth()->user()->shop_id)))
            ->when($request->return_status, fn($q) => $q->where('return_status', $request->return_status))
            ->when($request->return_type, fn($q) => $q->where('return_type', $request->return_type))
            ->latest()
            ->get();

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputcsv($file, [
                'Reference',
                'Original Sale',
                'Customer',
                'Items',
                'Subtotal',
                'Discount',
                'Return Amount',
                'Return Type',
                'Return Status',
                'Payment Method',
                'Cash Memo',
                'Entry Date',
                'Created At',
                'Note',
            ]);

            foreach ($rows as $row) {
                $itemsSummary = $row->items->map(fn($i) =>
                    ($i->product?->product_name ?? 'Unknown Product')
                    . ' x' . $i->qty
                    . ' @' . $i->price_on_sale
                )->implode(' | ');

                fputcsv($file, [
                    $row->reference,
                    $row->sale?->reference,
                    $row->customer?->full_name,
                    $itemsSummary,
                    $row->subtotal,
                    $row->discount,
                    $row->return_amount,
                    $row->return_type,
                    $row->return_status,
                    $row->payment_method,
                    $row->cash_memo,
                    optional($row->entry_date)->toDateString(),
                    $row->created_at?->format('Y-m-d'),
                    $row->note,
                ]);
            }

            fclose($file);
        };

        return Response::stream($callback, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    /**
     * A return added inside a sale is part of that sale: the sale's return
     * credit, paid and due were worked out with it. Changing or deleting it
     * here would leave the sale still showing the credit while the customer's
     * due goes up, so it can only be changed from the sale itself.
     */
    private function blockAppliedReturn(SaleReturn $saleReturn): ?\Illuminate\Http\RedirectResponse
    {
        if (! $saleReturn->applied_sale_id) {
            return null;
        }

        $reference = $saleReturn->appliedSale?->reference ?? 'its sale';

        return redirect()->route('sale-returns.index')
            ->with('error', 'Return '.$saleReturn->reference.' was added inside sale '.$reference.'. Edit or remove it from that sale.');
    }

    private function applyReturnEffects(SaleReturn $ret): void
    {
        $ret->loadMissing(['items', 'sale', 'appliedSale']);
        $shopId = $ret->restockShopId();

        foreach ($ret->items as $item) {
            if (! $shopId) {
                continue;
            }

            Stock::forShopProduct((int) $item->product_id, $shopId)
                ->increment('stock_qty', (float) $item->qty);

            app(StockLedger::class)->record((int) $item->product_id, $shopId, 'sale_return', 'in', (float) $item->qty, [
                'reference' => $ret->reference,
                'note' => 'Return sale',
                'source_type' => 'sale_return_item',
                'source_id' => $item->id,
                'link_type' => 'sale_return',
                'link_id' => $ret->id,
            ]);
        }

        if ($ret->customer_id) {
            $customer = Customer::find($ret->customer_id);

            if ($customer) {
                if ($ret->return_type !== 'exchange') {
                    $customer->decrement('total_sale', (float) $ret->return_amount);
                }

                $customer->recalculateDue();
            }
        }

        if ($ret->sale_id) {
            $sale = Sale::find($ret->sale_id);

            if ($sale) {
                $sale->update([
                    'status' => 'returned',
                ]);
            }
        }
    }

    private function reverseReturnEffects(SaleReturn $ret): void
    {
        $ret->loadMissing(['items', 'sale', 'appliedSale']);
        $shopId = $ret->restockShopId();

        foreach ($ret->items as $item) {
            if (! $shopId) {
                continue;
            }

            $stock = Stock::where('product_id', $item->product_id)
                ->where('shop_id', $shopId)
                ->first();

            if ($stock) {
                $stock->decrement('stock_qty', (float) $item->qty);
                app(StockLedger::class)->record((int) $item->product_id, $shopId, 'sale_return_reversal', 'out', (float) $item->qty, [
                    'reference' => $ret->reference,
                    'note' => 'Return reversed',
                    'source_type' => 'sale_return_item',
                    'source_id' => $item->id,
                    'link_type' => 'sale_return',
                    'link_id' => $ret->id,
                ]);
            }
        }

        if ($ret->customer_id) {
            $customer = Customer::find($ret->customer_id);

            if ($customer) {
                if ($ret->return_type !== 'exchange') {
                    $customer->increment('total_sale', (float) $ret->return_amount);
                }

                $customer->recalculateDue();
            }
        }

        $this->syncSaleStatus($ret);
    }

    private function syncSaleStatus(SaleReturn $ret): void
    {
        if (! $ret->sale_id) {
            return;
        }

        $sale = Sale::find($ret->sale_id);

        if (! $sale) {
            return;
        }

        $hasApprovedReturns = SaleReturn::where('sale_id', $sale->id)
            ->where('return_status', 'approved')
            ->where('id', '!=', $ret->id)
            ->exists();

        $sale->update([
            'status' => $hasApprovedReturns ? 'returned' : 'success',
        ]);
    }

    private function validateReturn(Request $request, ?int $returnId = null): array
    {
        return $request->validate([
            'reference'             => 'nullable|string|max:50|unique:sale_returns,reference,' . $returnId,
            'sale_id'               => 'nullable|exists:sales,id',
            'customer_id'           => 'nullable|exists:customers,id',
            'entry_date'            => 'required|date',
            'discount'              => 'nullable|numeric|min:0',
            'return_type'           => 'required|in:refund,exchange,credit',
            'return_status'         => 'required|in:pending,approved,rejected',
            'payment_method'        => 'nullable|string|max:100',
            'cash_memo'             => 'nullable|string|max:100',
            'note'                  => 'nullable|string|max:2000',

            'items'                 => 'required|array|min:1',
            'items.*.sale_id'       => 'nullable|exists:sales,id',
            'items.*.sale_item_id'  => 'nullable|exists:sale_items,id',
            'items.*.product_id'    => 'required|exists:products,id',
            'items.*.qty'           => 'required|numeric|min:0.01',
            'items.*.price_on_sale' => 'required|numeric|min:0',
        ]);
    }

    private function authorizeReturnShop(SaleReturn $saleReturn): void
    {
        if (auth()->user()->canManageAllShops()) {
            return;
        }

        $saleReturn->loadMissing('sale');
        abort_unless($saleReturn->sale?->shop_id === auth()->user()->shop_id, 403);
    }

    private function authorizeSaleShop(Sale $sale): void
    {
        if (auth()->user()->canManageAllShops()) {
            return;
        }

        abort_unless($sale->shop_id === auth()->user()->shop_id, 403);
    }
}
