<?php

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shop;
use App\Models\Stock;
use App\Models\User;
use Spatie\Permission\Middleware\PermissionMiddleware;

beforeEach(function () {
    $this->withoutMiddleware(PermissionMiddleware::class);

    $this->shop = Shop::create(['name' => 'Inaya Creation', 'code' => 'INAYA']);
    $this->user = User::factory()->create(['shop_id' => $this->shop->id]);
    $this->customer = Customer::create(['shop_id' => $this->shop->id, 'full_name' => 'Due Customer']);
    $this->product = Product::create(['product_name' => 'Dress', 'sku' => 'D-1', 'selling_price' => 100]);
    Stock::create(['product_id' => $this->product->id, 'shop_id' => $this->shop->id, 'stock_qty' => 50]);

    $this->makeSale = function (string $reference, float $price, array $extra = []) {
        $this->travel(1)->seconds();

        $this->actingAs($this->user)->post(route('sales.store'), array_merge([
            'reference' => $reference,
            'customer_id' => $this->customer->id,
            'payment_status' => 'due',
            'items' => [[
                'product_id' => $this->product->id,
                'qty' => 1,
                'price_on_sale' => $price,
            ]],
        ], $extra))->assertRedirect(route('sales.index'));

        return Sale::where('reference', $reference)->firstOrFail();
    };

    $this->invoiceDues = function (Sale $sale): array {
        $data = $this->actingAs($this->user)->get(route('sales.invoice', $sale))
            ->assertOk()
            ->viewData('customerPreviousDue');
        $total = $this->actingAs($this->user)->get(route('sales.invoice', $sale))
            ->viewData('customerTotalDue');

        return [(float) $data, (float) $total];
    };
});

it('drops a deleted earlier sale from a later invoice previous due', function () {
    $wrongSale = ($this->makeSale)('SALE-WRONG', 50000);
    $sale = ($this->makeSale)('SALE-REAL', 1000);

    expect(($this->invoiceDues)($sale))->toBe([50000.0, 51000.0]);

    $this->actingAs($this->user)->delete(route('sales.destroy', $wrongSale))
        ->assertRedirect(route('sales.index'));

    expect(($this->invoiceDues)($sale))->toBe([0.0, 1000.0])
        ->and((float) $this->customer->fresh()->due)->toBe(1000.0);
});

it('follows an earlier sale amount being corrected', function () {
    $earlier = ($this->makeSale)('SALE-EARLY', 50500);
    $sale = ($this->makeSale)('SALE-LATER', 1000);

    $this->travel(1)->seconds();
    $this->actingAs($this->user)->put(route('sales.update', $earlier), [
        'reference' => 'SALE-EARLY',
        'customer_id' => $this->customer->id,
        'payment_status' => 'due',
        'items' => [[
            'product_id' => $this->product->id,
            'qty' => 1,
            'price_on_sale' => 500,
        ]],
    ])->assertRedirect(route('sales.index'));

    expect(($this->invoiceDues)($sale))->toBe([500.0, 1500.0]);
});

it('counts bank payments and opening balance and ignores later activity', function () {
    $this->customer->update(['total_sale' => 3000, 'total_paid' => 0, 'due' => 3000]);

    $this->travel(1)->seconds();
    $this->actingAs($this->user)->post(route('bank-transactions.store'), [
        'shop_id' => $this->shop->id,
        'direction' => 'in',
        'bank_name' => 'Dutch Bangla Bank',
        'amount' => 1000,
        'date' => now()->toDateString(),
        'entry_type' => 'customer',
        'customer_id' => $this->customer->id,
    ])->assertRedirect(route('bank-transactions.index'));

    $sale = ($this->makeSale)('SALE-BANK', 500);

    expect(($this->invoiceDues)($sale))->toBe([2000.0, 2500.0]);

    // Activity after the sale must not change what this invoice prints.
    $this->travel(1)->seconds();
    $this->actingAs($this->user)->post(route('cash-transactions.store'), [
        'direction' => 'in',
        'type' => 'collection',
        'amount' => 700,
        'date' => now()->toDateString(),
        'customer_id' => $this->customer->id,
        'cash_entry_type' => 'customer',
    ])->assertRedirect(route('cash-transactions.index'));
    ($this->makeSale)('SALE-AFTER', 300);

    expect(($this->invoiceDues)($sale))->toBe([2000.0, 2500.0]);
});

it('works for old sales saved before due snapshots existed', function () {
    $this->customer->update(['total_sale' => 2000, 'total_paid' => 0, 'due' => 2000]);

    $this->travel(1)->seconds();
    $this->actingAs($this->user)->post(route('bank-transactions.store'), [
        'shop_id' => $this->shop->id,
        'direction' => 'in',
        'bank_name' => 'Dutch Bangla Bank',
        'amount' => 500,
        'date' => now()->toDateString(),
        'entry_type' => 'customer',
        'customer_id' => $this->customer->id,
    ])->assertRedirect(route('bank-transactions.index'));

    ($this->makeSale)('SALE-OLD-1', 4000);
    $sale = ($this->makeSale)('SALE-OLD-2', 1000);
    $sale->update(['customer_balance_before_sale' => null, 'customer_due_after_sale' => null]);

    // 2000 opening - 500 bank + 4000 earlier sale.
    expect(($this->invoiceDues)($sale))->toBe([5500.0, 6500.0]);
});

it('keeps later invoices right after editing a sale that has a return in it', function () {
    $first = ($this->makeSale)('SALE-FIRST', 2000);
    $firstItem = $first->items()->firstOrFail();

    $withReturn = ($this->makeSale)('SALE-WITH-RETURN', 1000, [
        'returns' => [[
            'sale_id' => $first->id,
            'sale_item_id' => $firstItem->id,
            'product_id' => $this->product->id,
            'qty' => 1,
        ]],
    ]);
    $last = ($this->makeSale)('SALE-LAST', 300);

    // 2000 - 2000 return + 1000 = 1000 before the last sale.
    expect(($this->invoiceDues)($last))->toBe([1000.0, 1300.0])
        ->and(($this->invoiceDues)($withReturn))->toBe([2000.0, 1000.0]);

    // Editing re-creates the return with a new date; invoices must not move.
    $this->travel(1)->seconds();
    $this->actingAs($this->user)->put(route('sales.update', $withReturn), [
        'reference' => 'SALE-WITH-RETURN',
        'customer_id' => $this->customer->id,
        'payment_status' => 'due',
        'items' => [[
            'product_id' => $this->product->id,
            'qty' => 1,
            'price_on_sale' => 1000,
        ]],
        'returns' => [[
            'sale_id' => $first->id,
            'sale_item_id' => $firstItem->id,
            'product_id' => $this->product->id,
            'qty' => 1,
        ]],
    ])->assertRedirect(route('sales.index'));

    expect(($this->invoiceDues)($last))->toBe([1000.0, 1300.0])
        ->and(($this->invoiceDues)($withReturn))->toBe([2000.0, 1000.0])
        ->and((float) $this->customer->fresh()->due)->toBe(1300.0);

    // Same for a sale saved before due snapshots existed.
    $last->update(['customer_balance_before_sale' => null, 'customer_due_after_sale' => null]);

    expect(($this->invoiceDues)($last))->toBe([1000.0, 1300.0]);
});

it('does not let a return added inside a sale be changed from the returns page', function () {
    $first = ($this->makeSale)('SALE-ONE', 2000);
    $firstItem = $first->items()->firstOrFail();
    ($this->makeSale)('SALE-TWO', 1000, [
        'returns' => [[
            'sale_id' => $first->id,
            'sale_item_id' => $firstItem->id,
            'product_id' => $this->product->id,
            'qty' => 1,
        ]],
    ]);

    $return = SaleReturn::whereNotNull('applied_sale_id')->sole();
    $dueBefore = (float) $this->customer->fresh()->due;

    $this->actingAs($this->user)->delete(route('sale-returns.destroy', $return))
        ->assertRedirect(route('sale-returns.index'))
        ->assertSessionHas('error');
    $this->actingAs($this->user)->get(route('sale-returns.edit', $return))
        ->assertRedirect(route('sale-returns.index'));
    $this->actingAs($this->user)->put(route('sale-returns.update', $return), [])
        ->assertRedirect(route('sale-returns.index'));

    expect(SaleReturn::find($return->id))->not->toBeNull()
        ->and((float) $this->customer->fresh()->due)->toBe($dueBefore);
});

it('protects the sale form from double submit', function () {
    $this->actingAs($this->user)->get(route('sales.create'))
        ->assertOk()
        ->assertSee('data-single-submit', false)
        ->assertSee('data-loading-text="Saving..."', false);
});
