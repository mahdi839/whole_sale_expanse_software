<?php

use App\Models\Employee;
use App\Models\Expense;
use App\Models\Salary;
use App\Models\SalaryAdvance;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->withoutMiddleware(PermissionMiddleware::class);

    Role::findOrCreate('Super Admin', 'web');
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->admin->assignRole('Super Admin');

    $this->shopA = Shop::create(['name' => 'Shop A', 'code' => 'A']);
    $this->shopB = Shop::create(['name' => 'Shop B', 'code' => 'B']);
});

it('only subtracts the selected shops employees salaries from net profit', function () {
    Sale::create(['reference' => 'S-A', 'shop_id' => $this->shopA->id, 'grand_total' => 1000, 'paid' => 1000, 'due' => 0, 'payment_status' => 'paid']);
    Sale::create(['reference' => 'S-B', 'shop_id' => $this->shopB->id, 'grand_total' => 500, 'paid' => 500, 'due' => 0, 'payment_status' => 'paid']);
    Expense::create(['reference' => 'E-A', 'shop_id' => $this->shopA->id, 'category' => 'Rent', 'amount' => 200, 'date' => now()]);

    $employeeA = Employee::create(['shop_id' => $this->shopA->id, 'name' => 'Staff A', 'salary_amount' => 100]);
    $employeeB = Employee::create(['shop_id' => $this->shopB->id, 'name' => 'Staff B', 'salary_amount' => 300]);
    $central = Employee::create(['shop_id' => null, 'name' => 'Head Office', 'salary_amount' => 50]);

    $month = now()->startOfMonth()->toDateString();
    Salary::create(['employee_id' => $employeeA->id, 'salary_month' => $month, 'amount' => 100]);
    Salary::create(['employee_id' => $employeeB->id, 'salary_month' => $month, 'amount' => 300]);
    Salary::create(['employee_id' => $central->id, 'salary_month' => $month, 'amount' => 50]);
    SalaryAdvance::create(['employee_id' => $employeeA->id, 'advance_month' => $month, 'amount' => 20]);

    $shopStats = $this->actingAs($this->admin)
        ->get(route('dashboard', ['shop_id' => $this->shopA->id]))
        ->assertOk()
        ->viewData('stats');

    // 1000 sales - 200 expense - 100 salary - 20 advance (Shop B and central staff excluded)
    expect((float) $shopStats['total_salaries'])->toBe(100.0)
        ->and((float) $shopStats['total_salary_advances'])->toBe(20.0)
        ->and((float) $shopStats['net_profit'])->toBe(680.0)
        ->and($shopStats['purchases_are_central'])->toBeTrue();

    $allStats = $this->actingAs($this->admin)
        ->get(route('dashboard', ['shop_id' => '']))
        ->assertOk()
        ->viewData('stats');

    // 1500 sales - 200 expense - 450 salaries - 20 advance
    expect((float) $allStats['total_salaries'])->toBe(450.0)
        ->and((float) $allStats['net_profit'])->toBe(830.0)
        ->and($allStats['purchases_are_central'])->toBeFalse();
});

it('adds up every day in a chart bar on long date ranges', function () {
    $from = now()->subDays(59)->startOfDay();

    foreach ([1, 2, 3, 40] as $offset) {
        $sale = Sale::create(['reference' => 'S-'.$offset, 'shop_id' => $this->shopA->id, 'grand_total' => 100, 'paid' => 100, 'due' => 0, 'payment_status' => 'paid']);
        $sale->forceFill(['created_at' => $from->copy()->addDays($offset)->setTime(12, 0)])->save();
    }

    $chartData = $this->actingAs($this->admin)
        ->get(route('dashboard', ['date_from' => $from->toDateString(), 'date_to' => now()->toDateString()]))
        ->assertOk()
        ->viewData('chartData');

    expect(array_sum($chartData))->toBe(400.0)
        ->and(count($chartData))->toBeLessThanOrEqual(31);
});

it('saves the shop chosen for an employee', function () {
    $this->actingAs($this->admin)->post(route('employees.store'), [
        'shop_id' => $this->shopB->id,
        'name' => 'New Staff',
        'salary_amount' => 5000,
    ])->assertRedirect(route('employees.index'));

    expect(Employee::where('name', 'New Staff')->value('shop_id'))->toBe($this->shopB->id);
});
