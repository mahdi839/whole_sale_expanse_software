<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Shop;
use Carbon\Carbon;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');

        $employees = Employee::query()
            ->with('shop')
            ->withSum('salaries as paid_salary_total', 'amount')
            ->withSum('salaryAdvances as advance_salary_total', 'amount')
            ->when($search, fn ($query) => $query->where(function ($sub) use ($search) {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('documents', 'like', "%{$search}%")
                    ->orWhere('employment_type', 'like', "%{$search}%");
            }))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('employees.index', compact('employees', 'search'));
    }

    public function create()
    {
        $employee = new Employee(['joining_date' => now()->toDateString()]);
        $shops = $this->shopOptions();

        return view('employees.create', compact('employee', 'shops'));
    }

    public function store(Request $request)
    {
        Employee::create($this->validated($request));

        return redirect()->route('employees.index')->with('success', 'Employee created successfully.');
    }

    public function show(Employee $employee)
    {
        $employee->load([
            'salaries' => fn ($query) => $query->latest('salary_month'),
            'salaryAdvances',
        ]);

        $advanceAmounts = $employee->salaryAdvances
            ->groupBy(fn ($advance) => $advance->advance_month?->format('Y-m'))
            ->map(fn ($advances) => (float) $advances->sum('amount'));

        $salaryByMonth = $employee->salaries->keyBy(fn ($salary) => $salary->salary_month?->format('Y-m'));

        $monthRows = $salaryByMonth->keys()
            ->merge($advanceAmounts->keys())
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->map(function (string $month) use ($salaryByMonth, $advanceAmounts) {
                $salary = $salaryByMonth->get($month);
                $advanceAmount = (float) ($advanceAmounts[$month] ?? 0);
                $salaryAmount = (float) ($salary->amount ?? 0);

                return [
                    'label' => Carbon::createFromFormat('Y-m', $month)->format('F Y'),
                    'salary_amount' => $salaryAmount,
                    'advance_amount' => $advanceAmount,
                    'total_paid' => $salaryAmount + $advanceAmount,
                    'submitted_at' => $salary?->created_at,
                    'note' => $salary?->note,
                ];
            });

        return view('employees.show', compact('employee', 'monthRows'));
    }

    public function edit(Employee $employee)
    {
        $shops = $this->shopOptions();

        return view('employees.edit', compact('employee', 'shops'));
    }

    public function update(Request $request, Employee $employee)
    {
        $employee->update($this->validated($request));

        return redirect()->route('employees.index')->with('success', 'Employee updated successfully.');
    }

    private function shopOptions()
    {
        return Shop::where('is_active', true)->orderBy('name')->get();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'shop_id' => 'nullable|exists:shops,id',
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:1000',
            'documents' => 'nullable|string|max:255',
            'employment_type' => 'nullable|string|max:100',
            'joining_date' => 'nullable|date',
            'salary_amount' => 'required|numeric|min:0',
        ]);

        // Shop users can only add/edit employees of their own shop.
        if (! auth()->user()->canManageAllShops()) {
            $data['shop_id'] = auth()->user()->shop_id;
        }

        return $data;
    }
}
