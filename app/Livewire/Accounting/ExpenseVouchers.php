<?php

declare(strict_types=1);

namespace App\Livewire\Accounting;

use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\ExpenseVoucher;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Services\ExpenseVoucherService;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Support\Money;
use App\Modules\Security\Services\PermissionResolver;
use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Petty Cash & Market Expenses')]
class ExpenseVouchers extends Component
{
    public string $postingDate = '';

    public string $category = 'kitchen_market';

    public string $payee = '';

    public string $description = '';

    public ?int $expenseGlAccountId = null;

    public ?int $bankAccountId = null;

    public string $amount = '';

    public string $referenceNo = '';

    public string $search = '';

    public string $categoryFilter = '';

    public ?string $feedback = null;

    public ?string $errorMessage = null;

    public function mount(CompanyContext $companyContext): void
    {
        $company = $companyContext->current();
        $this->postingDate = Carbon::today()->toDateString();
        $this->expenseGlAccountId = GlAccount::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('no', '6170')
            ->value('id')
            ?? GlAccount::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('account_category', 'expense')
                ->where('account_type', 'posting')
                ->where('direct_posting', true)
                ->orderBy('no')
                ->value('id');
        $this->bankAccountId = BankAccount::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('account_type', 'cash_till')
            ->where('is_active', true)
            ->value('id')
            ?? BankAccount::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->orderBy('no')
                ->value('id');
    }

    public function applyPreset(string $preset, CompanyContext $companyContext): void
    {
        $company = $companyContext->current();
        $map = [
            'gas' => ['category' => 'kitchen_gas', 'gl_no' => '6170', 'payee' => 'LPG / Charcoal Supplier', 'description' => '13kg LPG Gas Refill & Charcoal'],
            'market' => ['category' => 'kitchen_market', 'gl_no' => '6170', 'payee' => 'Fresh Market Vendor', 'description' => 'Tomatoes, Onions, Spices & Greens'],
            'cleaning' => ['category' => 'cleaning_supplies', 'gl_no' => '6160', 'payee' => 'Local Hardware / Supermarket', 'description' => 'Dish Soap, Serviettes & Disinfectant'],
            'utilities' => ['category' => 'utilities', 'gl_no' => '6120', 'payee' => 'Kenya Power / Water', 'description' => 'Electricity Token / Water Refill'],
        ];

        if (! isset($map[$preset])) {
            return;
        }

        $cfg = $map[$preset];
        $this->category = $cfg['category'];
        $this->payee = $cfg['payee'];
        $this->description = $cfg['description'];

        $glId = GlAccount::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('no', $cfg['gl_no'])
            ->value('id');
        if ($glId) {
            $this->expenseGlAccountId = $glId;
        }
    }

    public function submitVoucher(CompanyContext $companyContext, ExpenseVoucherService $service): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.expenses.create'), 403);
        $this->feedback = null;
        $this->errorMessage = null;

        $this->validate([
            'postingDate' => ['required', 'date'],
            'category' => ['required', 'string'],
            'payee' => ['required', 'string', 'max:140'],
            'description' => ['required', 'string', 'max:255'],
            'expenseGlAccountId' => ['required', 'integer'],
            'bankAccountId' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'referenceNo' => ['nullable', 'string', 'max:80'],
        ]);

        $company = $companyContext->current();

        try {
            $voucher = $service->recordAndPost($company, [
                'posting_date' => $this->postingDate,
                'category' => $this->category,
                'payee' => $this->payee,
                'description' => $this->description,
                'expense_gl_account_id' => $this->expenseGlAccountId,
                'bank_account_id' => $this->bankAccountId,
                'amount' => $this->amount,
                'reference_no' => $this->referenceNo,
            ], auth()->user());

            $this->feedback = "Voucher {$voucher->voucher_no} posted ({$company->currency_code} ".Money::format($voucher->amount).') to G/L Register #'.($voucher->glRegister?->no ?? '').'.';
            $this->reset(['payee', 'description', 'amount', 'referenceNo']);
        } catch (AccountingException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function reverseVoucher(int $voucherId, CompanyContext $companyContext, ExpenseVoucherService $service): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.expenses.reverse'), 403);
        $this->feedback = null;
        $this->errorMessage = null;

        $company = $companyContext->current();
        $voucher = ExpenseVoucher::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->findOrFail($voucherId);

        try {
            $service->reverse($company, $voucher, auth()->user());
            $this->feedback = "Voucher {$voucher->voucher_no} reversed safely with compensating G/L entries.";
        } catch (AccountingException $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function render(CompanyContext $companyContext, PermissionResolver $permissions): View
    {
        $company = $companyContext->current();
        $today = Carbon::today()->toDateString();
        $monthStart = Carbon::today()->startOfMonth()->toDateString();

        $allPosted = ExpenseVoucher::withoutGlobalScopes()
            ->with(['expenseAccount', 'bankAccount'])
            ->where('company_id', $company->id)
            ->where('status', 'posted')
            ->get();

        $todayTotal = '0.0000';
        $mtdKitchen = '0.0000';
        $mtdTotal = '0.0000';
        $mtdCash = '0.0000';
        $mtdMpesa = '0.0000';

        foreach ($allPosted as $v) {
            $dateStr = $v->posting_date->toDateString();
            if ($dateStr === $today) {
                $todayTotal = Money::add($todayTotal, $v->amount);
            }
            if ($dateStr >= $monthStart) {
                $mtdTotal = Money::add($mtdTotal, $v->amount);
                if ($v->expenseAccount?->no === '6170') {
                    $mtdKitchen = Money::add($mtdKitchen, $v->amount);
                }
                if ($v->bankAccount?->account_type === 'cash_till') {
                    $mtdCash = Money::add($mtdCash, $v->amount);
                } elseif ($v->bankAccount?->account_type === 'mpesa') {
                    $mtdMpesa = Money::add($mtdMpesa, $v->amount);
                }
            }
        }

        $vouchers = ExpenseVoucher::withoutGlobalScopes()
            ->with(['expenseAccount', 'bankAccount', 'glRegister', 'createdBy'])
            ->where('company_id', $company->id)
            ->when($this->categoryFilter !== '', fn ($q) => $q->where('category', $this->categoryFilter))
            ->when($this->search !== '', function ($q): void {
                $s = $this->search;
                $q->where(fn ($w) => $w->where('voucher_no', 'like', "%{$s}%")
                    ->orWhere('payee', 'like', "%{$s}%")
                    ->orWhere('description', 'like', "%{$s}%")
                    ->orWhere('reference_no', 'like', "%{$s}%"));
            })
            ->orderByDesc('posting_date')
            ->orderByDesc('id')
            ->get();

        $expenseAccounts = GlAccount::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('account_category', 'expense')
            ->where('account_type', 'posting')
            ->where('direct_posting', true)
            ->where('blocked', false)
            ->orderBy('no')
            ->get();

        $bankAccounts = BankAccount::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('no')
            ->get();

        $maxCap = $permissions->isSuper(auth()->user(), $company)
            ? null
            : $permissions->constraint(auth()->user(), $company, 'accounting.expenses.create', 'max_amount');

        return view('livewire.accounting.expense-vouchers', [
            'company' => $company,
            'categories' => ExpenseVoucherService::CATEGORIES,
            'vouchers' => $vouchers,
            'expenseAccounts' => $expenseAccounts,
            'bankAccounts' => $bankAccounts,
            'todayTotal' => $todayTotal,
            'mtdKitchen' => $mtdKitchen,
            'mtdTotal' => $mtdTotal,
            'mtdCash' => $mtdCash,
            'mtdMpesa' => $mtdMpesa,
            'maxCap' => ($maxCap !== null && (float) $maxCap > 0) ? (float) $maxCap : null,
        ]);
    }
}
