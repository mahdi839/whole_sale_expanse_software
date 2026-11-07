<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Salary;
use App\Models\SalaryAdvance;
use App\Models\Stock;
use App\Models\StockDistributionItem;
use App\Models\Shop;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $today = now()->toDateString();
        $dateFrom = $request->input('date_from', $today);
        $dateTo = $request->input('date_to', $today);
        $paymentStatus = $request->input('payment_status');
        $canViewProfit = auth()->user()->hasRole('Super Admin');
        $shopId = auth()->user()->canManageAllShops()
            ? ($request->filled('shop_id') ? (int) $request->input('shop_id') : null)
            : (auth()->user()->shop_id ?: -1);

        // ── Base query scopes ────────────────────────────────────────
        $saleScope = function ($q) use ($dateFrom, $dateTo, $paymentStatus, $shopId) {
            $q->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
                ->when($paymentStatus, fn ($q) => $q->where('payment_status', $paymentStatus))
                ->when($shopId, fn ($q) => $q->where('shop_id', $shopId));
        };

        $purchaseScope = function ($q) use ($dateFrom, $dateTo) {
            $q->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo));
        };

        $expenseScope = function ($q) use ($dateFrom, $dateTo, $shopId) {
            $q->when($dateFrom, fn ($q) => $q->whereDate('date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('date', '<=', $dateTo))
                ->when($shopId, fn ($q) => $q->where('shop_id', $shopId));
        };

        // Salaries/advances are counted on the day they were paid (same cash basis as expenses).
        // With a shop selected, only employees assigned to that shop are counted;
        // central employees (no shop) only appear under "All shops".
        $salaryScope = function ($q) use ($dateFrom, $dateTo, $shopId) {
            $q->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
                ->when($shopId, fn ($q) => $q->whereHas('employee', fn ($employee) => $employee->where('shop_id', $shopId)));
        };

        // Returns are dated by their entry date (same as the Sale Returns page) and follow
        // the shop and payment status of the sale they came from.
        $saleReturnScope = function ($q) use ($dateFrom, $dateTo, $shopId, $paymentStatus) {
            $q->where('return_status', 'approved')
                ->when($shopId || $paymentStatus, fn ($q) => $q->whereHas('sale', fn ($sale) => $sale
                    ->when($shopId, fn ($sale) => $sale->where('shop_id', $shopId))
                    ->when($paymentStatus, fn ($sale) => $sale->where('payment_status', $paymentStatus))))
                ->when($dateFrom, fn ($q) => $q->whereDate('entry_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('entry_date', '<=', $dateTo));
        };

        $purchaseReturnScope = function ($q) use ($dateFrom, $dateTo) {
            $q->where('return_status', 'approved')
                ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo));
        };

        // ── Summary cards ────────────────────────────────────────────
        $stockValue = Stock::query()
            ->join('products', 'products.id', '=', 'stocks.product_id')
            ->forExistingLocation()
            ->when($shopId, fn ($q) => $q->where('stocks.shop_id', $shopId))
            ->selectRaw('
                COALESCE(SUM(stocks.stock_qty), 0) as total_stock_qty,
                COALESCE(SUM(stocks.stock_qty * COALESCE(products.purchase_price, 0)), 0) as cost_value,
                COALESCE(SUM(stocks.stock_qty * COALESCE(products.selling_price, 0)), 0) as retail_value
            ')
            ->first();

        $pendingStockValue = StockDistributionItem::query()
            ->join('stock_distributions', 'stock_distributions.id', '=', 'stock_distribution_items.stock_distribution_id')
            ->join('products', 'products.id', '=', 'stock_distribution_items.product_id')
            ->where('stock_distributions.status', 'pending')
            ->when($shopId, fn ($q) => $q->where('stock_distributions.shop_id', $shopId))
            ->selectRaw('
                COALESCE(SUM(stock_distribution_items.qty), 0) as total_stock_qty,
                COALESCE(SUM(stock_distribution_items.qty * COALESCE(products.purchase_price, 0)), 0) as cost_value,
                COALESCE(SUM(stock_distribution_items.qty * COALESCE(products.selling_price, 0)), 0) as retail_value
            ')
            ->first();

        $stats = [
            'total_products' => Product::count(),
            'total_customers' => Customer::when($shopId, fn ($q) => $q->where('shop_id', $shopId))->count(),
            'total_stock_qty' => (float) ($stockValue->total_stock_qty ?? 0),
            'total_stock_cost_value' => (float) ($stockValue->cost_value ?? 0),
            'total_stock_retail_value' => (float) ($stockValue->retail_value ?? 0),
            'pending_stock_qty' => (float) ($pendingStockValue->total_stock_qty ?? 0),
            'pending_stock_cost_value' => (float) ($pendingStockValue->cost_value ?? 0),
            'pending_stock_retail_value' => (float) ($pendingStockValue->retail_value ?? 0),
            'stock_scope_label' => $shopId ? 'Assigned shop' : 'Central + shops',
            // Purchases are made centrally (no shop on purchases), so they never follow the shop filter.
            'purchases_are_central' => (bool) $shopId,
            'total_sales' => Sale::where($saleScope)->sum('grand_total'),
            'total_sales_due' => Sale::where($saleScope)->sum('due'),
            'total_sale_returns' => SaleReturn::where($saleReturnScope)->sum('return_amount'),
            'total_purchases' => Purchase::where($purchaseScope)->sum('grand_total'),
            'total_purchase_returns' => PurchaseReturn::where($purchaseReturnScope)->sum('return_amount'),
            'total_purchase_due' => Purchase::where($purchaseScope)->sum('due_amount'),
            'total_expenses' => Expense::where($expenseScope)->sum('amount'),
            'total_salaries' => Salary::where($salaryScope)->sum('amount'),
            'total_salary_advances' => SalaryAdvance::where($salaryScope)->sum('amount'),
            'total_item_profit' => 0,
            'net_profit' => 0,
        ];

        if ($canViewProfit) {
            $cogs = DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->when($shopId, fn ($q) => $q->where('sales.shop_id', $shopId))
                ->when($dateFrom, fn ($q) => $q->whereDate('sales.created_at', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('sales.created_at', '<=', $dateTo))
                ->when($paymentStatus, fn ($q) => $q->where('sales.payment_status', $paymentStatus))
                ->selectRaw('COALESCE(SUM(sale_items.qty * sale_items.cost_price), 0) as cogs')
                ->value('cogs');

            $returnProfit = DB::table('sale_return_items')
                ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                ->leftJoin('sale_items', 'sale_items.id', '=', 'sale_return_items.sale_item_id')
                ->leftJoin('products', 'products.id', '=', 'sale_return_items.product_id')
                ->leftJoin('sales as origin_sales', 'origin_sales.id', '=', 'sale_returns.sale_id')
                ->where('sale_returns.return_status', 'approved')
                ->when($shopId, fn ($q) => $q->where('origin_sales.shop_id', $shopId))
                ->when($paymentStatus, fn ($q) => $q->where('origin_sales.payment_status', $paymentStatus))
                ->when($dateFrom, fn ($q) => $q->whereDate('sale_returns.entry_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('sale_returns.entry_date', '<=', $dateTo))
                ->selectRaw('COALESCE(SUM(sale_return_items.line_total - (sale_return_items.qty * COALESCE(sale_items.cost_price, products.purchase_price, 0))), 0) as profit')
                ->value('profit');

            $stats['total_item_profit'] = (float) $stats['total_sales'] - (float) $cogs - (float) $returnProfit;

            $stats['net_profit'] =
                (float) $stats['total_item_profit']
                - (float) $stats['total_expenses']
                - (float) $stats['total_salaries']
                - (float) $stats['total_salary_advances'];
        }
        // ── Sales last 7 days OR within date range chart ─────────────
        $chartDays = 6;
        $chartStart = $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : now()->subDays($chartDays)->startOfDay();
        $chartEnd = $dateTo ? Carbon::parse($dateTo)->endOfDay() : now()->endOfDay();

        $salesChart = Sale::selectRaw('DATE(created_at) as day, SUM(grand_total) as total')
            ->whereBetween('created_at', [$chartStart, $chartEnd])
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->when($paymentStatus, fn ($q) => $q->where('payment_status', $paymentStatus))
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        $chartLabels = [];
        $chartData = [];
        $diff = $chartStart->diffInDays($chartEnd);
        $step = $diff > 30 ? (int) ceil($diff / 30) : 1;

        $cursor = $chartStart->copy();
        $lastDay = $chartEnd->copy()->startOfDay();

        // Each bar covers $step days and adds up every day in it, so no sales are skipped on long ranges.
        while ($cursor->lte($lastDay)) {
            $bucketEnd = $cursor->copy()->addDays($step - 1);
            if ($bucketEnd->gt($lastDay)) {
                $bucketEnd = $lastDay->copy();
            }

            $total = 0.0;
            for ($day = $cursor->copy(); $day->lte($bucketEnd); $day->addDay()) {
                $total += (float) ($salesChart[$day->toDateString()] ?? 0);
            }

            $chartLabels[] = $step > 1 && ! $bucketEnd->isSameDay($cursor)
                ? $cursor->format('d M').' – '.$bucketEnd->format('d M')
                : $cursor->format('d M');
            $chartData[] = $total;
            $cursor->addDays($step);
        }

        // ── Top 10 selling products ──────────────────────────────────
        $topProducts = DB::table('sale_items')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->selectRaw('products.product_name, SUM(sale_items.qty) as total_qty, SUM(sale_items.line_total) as total_revenue')
            ->when($shopId, fn ($q) => $q->where('sales.shop_id', $shopId))
            ->when($dateFrom, fn ($q) => $q->whereDate('sales.created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('sales.created_at', '<=', $dateTo))
            ->when($paymentStatus, fn ($q) => $q->where('sales.payment_status', $paymentStatus))
            ->groupBy('products.id', 'products.product_name')
            ->orderByDesc('total_qty')
            ->limit(10)
            ->get();

        // ── Top 7 customers ──────────────────────────────────────────
        if ($dateFrom || $dateTo || $paymentStatus) {
            $topCustomers = DB::table('sales')
                ->join('customers', 'customers.id', '=', 'sales.customer_id')
                ->selectRaw('customers.full_name, SUM(sales.grand_total) as total_sale, SUM(sales.paid) as total_paid, SUM(sales.due) as due')
                ->when($shopId, fn ($q) => $q->where('sales.shop_id', $shopId))
                ->when($dateFrom, fn ($q) => $q->whereDate('sales.created_at', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('sales.created_at', '<=', $dateTo))
                ->when($paymentStatus, fn ($q) => $q->where('sales.payment_status', $paymentStatus))
                ->groupBy('customers.id', 'customers.full_name')
                ->orderByDesc('total_sale')
                ->limit(7)
                ->get();
        } elseif (! $shopId) {
            $topCustomers = Customer::orderByDesc('total_sale')
                ->limit(7)
                ->get(['full_name', 'total_sale', 'total_paid', 'due']);
        } else {
            $topCustomers = DB::table('sales')
                ->join('customers', 'customers.id', '=', 'sales.customer_id')
                ->where('sales.shop_id', $shopId)
                ->selectRaw('customers.full_name, SUM(sales.grand_total) as total_sale, SUM(sales.paid) as total_paid, SUM(sales.due) as due')
                ->groupBy('customers.id', 'customers.full_name')
                ->orderByDesc('total_sale')
                ->limit(7)
                ->get();
        }

        // ── Low stock alerts ─────────────────────────────────────────
        $lowStock = Stock::with('product')
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->where('stock_qty', '<=', 10)
            ->orderBy('stock_qty')
            ->limit(6)
            ->get();

        // ── Recent 10 sales ──────────────────────────────────────────
        $recentSales = Sale::with(['customer', 'items'])
            ->when($shopId, fn ($q) => $q->where('shop_id', $shopId))
            ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->when($paymentStatus, fn ($q) => $q->where('payment_status', $paymentStatus))
            ->latest()
            ->limit(10)
            ->get();

        $filters = compact('dateFrom', 'dateTo', 'paymentStatus', 'shopId');
        $shops = auth()->user()->canManageAllShops() ? Shop::where('is_active', true)->orderBy('name')->get() : collect();

        return view('dashboard', compact(
            'stats',
            'chartLabels',
            'chartData',
            'topProducts',
            'topCustomers',
            'lowStock',
            'recentSales',
            'filters',
            'canViewProfit',
            'shops',
        ));
    }
}
