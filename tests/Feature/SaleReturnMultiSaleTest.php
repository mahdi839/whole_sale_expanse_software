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
    $this->customer = Customer::create(['shop_id' => $this->shop->id, 'full_name' => 'Return Customer']);
    $this->dress = Product::create(['product_name' => 'Dress', 'sku' => 'D-1', 'selling_price' => 1000]);
    $this->scarf = Product::create(['product_name' => 'Scarf', 'sku' => 'S-1', 'selling_price' => 500]);
    Stock::create(['product_id' => $this->dress->id, 'shop_id' => $this->shop->id, 'stock_qty' => 20]);
    Stock::create(['product_id' => $this->scarf->id, 'shop_id' => $this->shop->id, 'stock_qty' => 20]);

    $this->makeSale = function (string $reference, Product $product, float $price, ?Customer $customer = null) {
        $this->travel(1)->seconds();

        $this->actingAs($this->user)->post(route('sales.store'), [
            'reference' => $reference,
            'customer_id' => ($customer ?? $this->customer)->id,
            'payment_status' => 'due',
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'price_on_sale' => $price,
            ]],
        ])->assertRedirect(route('sales.index'));

        return Sale::where('reference', $reference)->with('items')->firstOrFail();
    };

    $this->returnRow = fn (Sale $sale, float $qty = 1) => [
        'sale_id' => $sale->id,
        'sale_item_id' => $sale->items->first()->id,
        'product_id' => $sale->items->first()->product_id,
        'qty' => $qty,
        'price_on_sale' => (float) $sale->items->first()->price_on_sale,
    ];

    $this->postReturn = function (array $items, array $extra = []) {
        $this->travel(1)->seconds();

        return $this->actingAs($this->user)->post(route('sale-returns.store'), array_merge([
            'customer_id' => $this->customer->id,
            'entry_date' => now()->toDateString(),
            'return_type' => 'credit',
            'return_status' => 'approved',
            'items' => $items,
        ], $extra));
    };
});

it('saves one return per sale when products come from several sales', function () {
    $saleA = ($this->makeSale)('SALE-A', $this->dress, 1000);
    $saleB = ($this->makeSale)('SALE-B', $this->scarf, 500);

    expect((float) $this->customer->fresh()->due)->toBe(3000.0);

    ($this->postReturn)([
        ($this->returnRow)($saleA, 1),
        ($this->returnRow)($saleB, 2),
    ], ['discount' => 200, 'reference' => 'RET-000050'])
        ->assertRedirect(route('sale-returns.index'))
        ->assertSessionHas('success');

    $returns = SaleReturn::orderBy('id')->get();

    expect($returns)->toHaveCount(2)
        ->and($returns[0]->reference)->toBe('RET-000050')
        ->and($returns[1]->reference)->toBe('RET-000051')
        ->and($returns[0]->sale_id)->toBe($saleA->id)
        ->and($returns[1]->sale_id)->toBe($saleB->id)
        // 200 discount shared 1000 : 1000.
        ->and((float) $returns[0]->discount)->toBe(100.0)
        ->and((float) $returns[1]->discount)->toBe(100.0)
        ->and((float) $returns[0]->return_amount)->toBe(900.0)
        ->and((float) $returns[1]->return_amount)->toBe(900.0)
        ->and((float) $this->customer->fresh()->due)->toBe(1200.0)
        ->and($saleA->fresh()->status)->toBe('returned')
        ->and($saleB->fresh()->status)->toBe('returned')
        ->and((float) Stock::where('product_id', $this->dress->id)->value('stock_qty'))->toBe(19.0)
        ->and((float) Stock::where('product_id', $this->scarf->id)->value('stock_qty'))->toBe(20.0);
});

it('keeps the single sale return exactly as before', function () {
    $sale = ($this->makeSale)('SALE-ONE', $this->dress, 1000);
    $row = ($this->returnRow)($sale, 1);
    unset($row['sale_id']);

    ($this->postReturn)([$row], ['sale_id' => $sale->id, 'discount' => 50])
        ->assertRedirect(route('sale-returns.index'));

    $return = SaleReturn::sole();

    expect($return->sale_id)->toBe($sale->id)
        ->and((float) $return->discount)->toBe(50.0)
        ->and((float) $return->return_amount)->toBe(950.0)
        ->and((float) $this->customer->fresh()->due)->toBe(1050.0);
});

it('rejects sales of different customers in one return', function () {
    $other = Customer::create(['shop_id' => $this->shop->id, 'full_name' => 'Other Customer']);
    $saleA = ($this->makeSale)('SALE-MINE', $this->dress, 1000);
    $saleB = ($this->makeSale)('SALE-OTHER', $this->scarf, 500, $other);

    ($this->postReturn)([
        ($this->returnRow)($saleA),
        ($this->returnRow)($saleB),
    ])->assertSessionHasErrors('items');

    expect(SaleReturn::count())->toBe(0)
        ->and((float) $this->customer->fresh()->due)->toBe(2000.0);
});

it('rejects a sale item that is not from the sale chosen in its row', function () {
    $saleA = ($this->makeSale)('SALE-X', $this->dress, 1000);
    $saleB = ($this->makeSale)('SALE-Y', $this->scarf, 500);
    $row = ($this->returnRow)($saleA);
    $row['sale_id'] = $saleB->id;

    ($this->postReturn)([$row])->assertSessionHasErrors('items.0.sale_item_id');

    expect(SaleReturn::count())->toBe(0);
});

it('shows a sale per row only on the new return page', function () {
    $sale = ($this->makeSale)('SALE-PAGE', $this->dress, 1000);

    $this->actingAs($this->user)->get(route('sale-returns.create'))
        ->assertOk()
        ->assertSee('items[0][sale_id]', false)
        ->assertSee('Add Products From Sale')
        ->assertSee('data-single-submit', false)
        ->assertSee('data-loading-text="Saving..."', false);

    ($this->postReturn)([($this->returnRow)($sale)], ['return_status' => 'pending']);

    $this->actingAs($this->user)->get(route('sale-returns.edit', SaleReturn::sole()))
        ->assertOk()
        ->assertDontSee('items[0][sale_id]', false)
        ->assertSee('Original Sale')
        ->assertSee('data-loading-text="Updating..."', false);
});

it('shows the return type on the sales list and the return history on the sale page', function () {
    $sale = ($this->makeSale)('SALE-HIST', $this->dress, 1000);
    ($this->postReturn)([($this->returnRow)($sale, 1)], ['reference' => 'RET-000077'])
        ->assertRedirect(route('sale-returns.index'));

    $day = $sale->created_at->toDateString();

    $this->actingAs($this->user)->get(route('sales.index', ['date_from' => $day, 'date_to' => $day]))
        ->assertOk()
        ->assertSee('Returned (Credit)');

    $this->actingAs($this->user)->get(route('sales.show', $sale))
        ->assertOk()
        ->assertSee('Return History')
        ->assertSee('RET-000077')
        ->assertSeeInOrder(['1 qty', 'returned']);
});
