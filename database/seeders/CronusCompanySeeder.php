<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankAccountPostingGroup;
use App\Modules\Accounting\Models\Customer;
use App\Modules\Accounting\Models\CustomerPostingGroup;
use App\Modules\Accounting\Models\Dimension;
use App\Modules\Accounting\Models\DimensionValue;
use App\Modules\Accounting\Models\GenBusPostingGroup;
use App\Modules\Accounting\Models\GeneralPostingSetup;
use App\Modules\Accounting\Models\GenJournalBatch;
use App\Modules\Accounting\Models\GenProdPostingGroup;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\InventoryPostingGroup;
use App\Modules\Accounting\Models\InventoryPostingSetup;
use App\Modules\Accounting\Models\VatBusPostingGroup;
use App\Modules\Accounting\Models\VatPostingSetup;
use App\Modules\Accounting\Models\VatProdPostingGroup;
use App\Modules\Accounting\Models\Vendor;
use App\Modules\Accounting\Models\VendorPostingGroup;
use App\Modules\Accounting\Services\DimensionSetService;
use App\Modules\Accounting\Services\ExpenseVoucherService;
use App\Modules\Accounting\Services\GlPostingService;
use App\Modules\Company\Models\Company;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Core\Models\NoSeries;
use App\Modules\Core\Models\NoSeriesLine;
use App\Modules\Core\Services\FeatureService;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\ItemRecipe;
use App\Modules\Inventory\Models\ItemRecipeLine;
use App\Modules\Inventory\Models\ItemUnitOfMeasure;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Services\ItemPostingService;
use App\Modules\Pos\Models\PosTable;
use App\Modules\Pos\Services\PosCheckoutService;
use App\Modules\Pos\Services\ShiftService;
use App\Modules\Purchasing\Services\PurchasingService;
use App\Modules\Security\Models\Permission;
use App\Modules\Security\Models\Role;
use App\Modules\Security\Services\PermissionResolver;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CronusCompanySeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PermissionTreeSeeder::class);

        $existing = Company::query()->where('code', 'CRONUS')->first();
        if ($existing) {
            return;
        }

        $company = Company::create([
            'code' => 'CRONUS',
            'name' => 'CRONUS Bar & Lounge (Kenya)',
            'legal_name' => 'CRONUS Hospitality Demo Ltd',
            'currency_code' => 'KES',
            'tax_pin' => 'P051234567Z',
            'is_demo' => true,
            'is_active' => true,
            'experience_tier' => FeatureService::TIER_FULL_ERP,
            'settings' => [
                'city' => 'Nairobi',
                'country' => 'KE',
                'receipt_footer' => 'Thank you for visiting CRONUS Bar & Lounge!',
            ],
        ]);

        app(FeatureService::class)->applyExperienceTier($company, FeatureService::TIER_FULL_ERP);

        // Seed Users
        $admin = $this->upsertUser('CRONUS Admin', 'admin@cronus.co.ke');
        $owner = $this->upsertUser('James Kamau (Owner)', 'owner@cronus.co.ke');
        $accountant = $this->upsertUser('Grace Wanjiku (Accountant)', 'accountant@cronus.co.ke');
        $cashier = $this->upsertUser('Kevin Otieno (Cashier)', 'cashier@cronus.co.ke');

        // Seed BC-style Starter Roles & Pyramid Permissions
        $permResolver = app(PermissionResolver::class);
        $perms = Permission::all()->keyBy('code');

        $superRole = $this->createRole($company, 'SUPER', 'Super Administrator', 'Full unrestricted system access.', true, true);
        $ownerRole = $this->createRole($company, 'OWNER', 'Bar Owner / Director', 'Full oversight of financials, reporting, roles, and companies.', true, false);
        $accountantRole = $this->createRole($company, 'ACCOUNTANT', 'Chief Accountant', 'Full accounting, COA, posting setup, journals, and statements.', true, false);
        $managerRole = $this->createRole($company, 'BAR_MANAGER', 'Bar Manager', 'Inventory, purchasing, POS supervision, shifts, and operational reports.', true, false);
        $supervisorRole = $this->createRole($company, 'SUPERVISOR', 'Floor Supervisor', 'POS voids, discounts up to 20%, shift variance approvals.', true, false);
        $cashierRole = $this->createRole($company, 'CASHIER', 'POS Cashier', 'Sales terminal, cash/M-Pesa manual, blind shift close, max 5% discount.', true, false);
        $storekeeperRole = $this->createRole($company, 'STOREKEEPER', 'Storekeeper', 'Stock adjustments, purchases receipt, and item ledger view.', true, false);
        $waiterRole = $this->createRole($company, 'WAITER', 'Waiter / Server', 'Table ordering and bill capture only.', true, false);

        // Assign Pyramid Rules (module allow + surgical leaf deny overrides + numeric constraints)
        $grant = function (Role $role, string $code, string $effect = 'allow', ?array $constraints = null) use ($permResolver, $perms): void {
            if (isset($perms[$code])) {
                $permResolver->setRolePermission($role, $perms[$code]->id, $effect, $constraints);
            }
        };

        // OWNER: everything except deleting system roles/deactivating company
        foreach (['core', 'company', 'security', 'accounting', 'inventory', 'pos', 'purchasing', 'payments', 'reporting'] as $mod) {
            $grant($ownerRole, $mod, 'allow');
        }
        $grant($ownerRole, 'pos.sales.discount.apply', 'allow', ['max_percent' => 100]);
        $grant($ownerRole, 'company.deactivate', 'deny');

        // ACCOUNTANT: full accounting + read-only inventory + reporting
        $grant($accountantRole, 'company.list');
        $grant($accountantRole, 'company.switch');
        $grant($accountantRole, 'accounting');
        $grant($accountantRole, 'inventory.items.view');
        $grant($accountantRole, 'inventory.ledger');
        $grant($accountantRole, 'reporting');
        $grant($accountantRole, 'core.audit_log.view');

        // BAR_MANAGER
        $grant($managerRole, 'company.switch');
        $grant($managerRole, 'inventory');
        $grant($managerRole, 'pos');
        $grant($managerRole, 'pos.sales.discount.apply', 'allow', ['max_percent' => 30]);
        $grant($managerRole, 'purchasing');
        $grant($managerRole, 'payments');
        $grant($managerRole, 'reporting.dashboard.view');
        $grant($managerRole, 'reporting.qa.ask');
        $grant($managerRole, 'accounting.coa.view');
        $grant($managerRole, 'accounting.expenses.view');
        $grant($managerRole, 'accounting.expenses.create');

        // SUPERVISOR
        $grant($supervisorRole, 'pos');
        $grant($supervisorRole, 'pos.sales.discount.apply', 'allow', ['max_percent' => 20]);
        $grant($supervisorRole, 'payments');
        $grant($supervisorRole, 'inventory.items.view');
        $grant($supervisorRole, 'inventory.adjustments.wastage');
        $grant($supervisorRole, 'reporting.dashboard.view');
        $grant($supervisorRole, 'reporting.dashboard.profit_margins', 'deny');
        $grant($supervisorRole, 'accounting.expenses.view');
        $grant($supervisorRole, 'accounting.expenses.create', 'allow', ['max_amount' => 10000]);

        // CASHIER (blind shift count demonstrated via leaf deny!)
        $grant($cashierRole, 'pos.terminal.access');
        $grant($cashierRole, 'pos.terminal.sell');
        $grant($cashierRole, 'pos.sales.discount.apply', 'allow', ['max_percent' => 5]);
        $grant($cashierRole, 'pos.shifts.open');
        $grant($cashierRole, 'pos.shifts.close');
        $grant($cashierRole, 'pos.shifts.view_expected_cash', 'deny');
        $grant($cashierRole, 'pos.sales.void.receipt', 'deny');
        $grant($cashierRole, 'pos.sales.refund.process', 'deny');
        $grant($cashierRole, 'payments.cash');
        $grant($cashierRole, 'payments.mpesa.manual');
        $grant($cashierRole, 'payments.card');
        $grant($cashierRole, 'payments.split');
        $grant($cashierRole, 'inventory.items.view');

        // STOREKEEPER
        $grant($storekeeperRole, 'inventory.items.view');
        $grant($storekeeperRole, 'inventory.ledger.view');
        $grant($storekeeperRole, 'inventory.adjustments.positive');
        $grant($storekeeperRole, 'inventory.adjustments.wastage');
        $grant($storekeeperRole, 'inventory.adjustments.transfer');
        $grant($storekeeperRole, 'purchasing.vendors.view');
        $grant($storekeeperRole, 'purchasing.orders.receive');

        // WAITER
        $grant($waiterRole, 'pos.tables');
        $grant($waiterRole, 'pos.terminal.access');
        $grant($waiterRole, 'inventory.items.view');

        // Attach users to CRONUS
        $this->attachUser($company, $admin, $superRole, true);
        $this->attachUser($company, $owner, $ownerRole, true);
        $this->attachUser($company, $accountant, $accountantRole, true);
        $this->attachUser($company, $cashier, $cashierRole, true);

        // Number Series
        $gjSeries = $this->createNoSeries($company, 'GJ', 'General Journals', 'GJ-');
        $this->createNoSeries($company, 'POS', 'POS Sales Receipts', 'POS-');
        $this->createNoSeries($company, 'SI', 'Sales Invoices', 'SI-');
        $this->createNoSeries($company, 'PI', 'Purchase Invoices', 'PI-');
        $this->createNoSeries($company, 'ADJ', 'Inventory Adjustments', 'ADJ-');
        $this->createNoSeries($company, 'SHF', 'Cashier Shifts', 'SHF-');
        $this->createNoSeries($company, 'CUST', 'Customers', 'C-');
        $this->createNoSeries($company, 'VEND', 'Vendors', 'V-');
        $this->createNoSeries($company, 'EXP', 'Expense Vouchers', 'EXP-');

        // Accounting Periods (Full 2026 fiscal year)
        $year = (int) Carbon::today()->year;
        for ($month = 1; $month <= 12; $month++) {
            $start = Carbon::create($year, $month, 1)->startOfMonth();
            $end = $start->copy()->endOfMonth();
            AccountingPeriod::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'name' => $start->format('M Y'),
                'starting_date' => $start->toDateString(),
                'ending_date' => $end->toDateString(),
                'new_fiscal_year' => $month === 1,
                'closed' => false,
                'date_locked' => false,
            ]);
        }

        // Dimensions
        $dimBranch = Dimension::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'BRANCH', 'name' => 'Branch / Outlet', 'is_global_1' => true]);
        $dimTill = Dimension::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'TILL', 'name' => 'POS Till / Counter', 'is_global_2' => true]);
        $dvMain = DimensionValue::withoutGlobalScopes()->create(['company_id' => $company->id, 'dimension_id' => $dimBranch->id, 'code' => 'WESTLANDS', 'name' => 'Westlands Flagship']);
        $dvTill1 = DimensionValue::withoutGlobalScopes()->create(['company_id' => $company->id, 'dimension_id' => $dimTill->id, 'code' => 'TILL-01', 'name' => 'Main Counter Till 1']);
        DimensionValue::withoutGlobalScopes()->create(['company_id' => $company->id, 'dimension_id' => $dimTill->id, 'code' => 'TILL-02', 'name' => 'VIP Lounge Till 2']);

        $dimSetMain = app(DimensionSetService::class)->resolveOrCreate($company, [$dvMain->id, $dvTill1->id]);

        // Locations
        $locMainBar = Location::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'MAIN-BAR', 'name' => 'Main Bar Counter', 'is_default' => true, 'is_pos_location' => true]);
        $locColdStore = Location::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'COLD-STORE', 'name' => 'Main Cold Store', 'is_default' => false, 'is_pos_location' => false]);
        Location::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'VIP-LOUNGE', 'name' => 'VIP Lounge Bar', 'is_default' => false, 'is_pos_location' => true]);

        // Posting Group Codes
        $gbWalkin = GenBusPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'WALKIN-POS', 'description' => 'Walk-in POS Customers']);
        $gbCorp = GenBusPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'CORPORATE', 'description' => 'Corporate / Credit Tab Customers']);
        $gbVendor = GenBusPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'LOCAL-VEND', 'description' => 'Local Beverage Suppliers']);

        $gpBeer = GenProdPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'BEER', 'description' => 'Beers & Ciders']);
        $gpSpirits = GenProdPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'SPIRITS', 'description' => 'Whisky, Gin, Vodka & Spirits']);
        $gpWines = GenProdPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'WINES', 'description' => 'Wines & Champagne']);
        $gpSoft = GenProdPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'SOFT-DRINK', 'description' => 'Sodas, Water & Mixers']);
        $gpFood = GenProdPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'FOOD', 'description' => 'Food, Grill & Bar Bites']);

        $invBar = InventoryPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'BAR-STOCK', 'description' => 'Standard Bottled Bar Stock']);
        $invSpirits = InventoryPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'SPIRITS-STK', 'description' => 'High-Value Spirits Inventory']);
        $invKitchen = InventoryPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'KITCHEN-STK', 'description' => 'Kitchen & Food Stock']);

        $vbDom = VatBusPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'DOMESTIC', 'description' => 'Domestic Kenya Taxable']);
        $vp16 = VatProdPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'VAT16', 'description' => 'Standard 16% VAT']);
        $vpExempt = VatProdPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'EXEMPT', 'description' => 'VAT Exempt']);

        // Business Central-Style Chart of Accounts (Kenyan Bar & Lounge)
        $glRows = [
            ['1000', 'ASSETS', 'balance_sheet', 'assets', 'heading', null, 0, false],
            ['1010', 'Current Assets', 'balance_sheet', 'assets', 'begin_total', null, 1, false],
            ['1110', 'Cash Till 01 (Main Counter)', 'balance_sheet', 'assets', 'posting', null, 2, false],
            ['1120', 'M-Pesa Till Clearing', 'balance_sheet', 'assets', 'posting', null, 2, false],
            ['1130', 'KCB Main Operating Bank', 'balance_sheet', 'assets', 'posting', null, 2, true],
            ['1140', 'Card / PDQ Clearing', 'balance_sheet', 'assets', 'posting', null, 2, false],
            ['1210', 'Accounts Receivable (Tabs)', 'balance_sheet', 'assets', 'posting', null, 2, false],
            ['1310', 'Inventory - Bar Stock', 'balance_sheet', 'assets', 'posting', null, 2, false],
            ['1320', 'Inventory - Spirits Stock', 'balance_sheet', 'assets', 'posting', null, 2, false],
            ['1330', 'Inventory - Kitchen & Food Stock', 'balance_sheet', 'assets', 'posting', null, 2, false],
            ['1399', 'Total Current Assets', 'balance_sheet', 'assets', 'end_total', '1110..1330', 1, false],
            ['1500', 'Bar Equipment & Furniture', 'balance_sheet', 'assets', 'posting', null, 1, true],
            ['1999', 'TOTAL ASSETS', 'balance_sheet', 'assets', 'total', '1110..1500', 0, false],

            ['2000', 'LIABILITIES', 'balance_sheet', 'liabilities', 'heading', null, 0, false],
            ['2110', 'Accounts Payable (Suppliers)', 'balance_sheet', 'liabilities', 'posting', null, 1, false],
            ['2210', 'VAT Output Payable (16%)', 'balance_sheet', 'liabilities', 'posting', null, 1, false],
            ['2220', 'VAT Input Receivable (16%)', 'balance_sheet', 'liabilities', 'posting', null, 1, false],
            ['2999', 'TOTAL LIABILITIES', 'balance_sheet', 'liabilities', 'total', '2110..2220', 0, false],

            ['3000', 'EQUITY', 'balance_sheet', 'equity', 'heading', null, 0, false],
            ['3100', 'Owner Capital / Share Capital', 'balance_sheet', 'equity', 'posting', null, 1, true],
            ['3200', 'Retained Earnings', 'balance_sheet', 'equity', 'posting', null, 1, true],
            ['3999', 'TOTAL EQUITY', 'balance_sheet', 'equity', 'total', '3100..3200', 0, false],

            ['4000', 'SALES REVENUE', 'income_statement', 'income', 'heading', null, 0, false],
            ['4110', 'Beer & Cider Sales', 'income_statement', 'income', 'posting', null, 1, false],
            ['4120', 'Spirits & Shots Sales', 'income_statement', 'income', 'posting', null, 1, false],
            ['4130', 'Wines & Champagne Sales', 'income_statement', 'income', 'posting', null, 1, false],
            ['4140', 'Soft Drinks & Mixers Sales', 'income_statement', 'income', 'posting', null, 1, false],
            ['4150', 'Food & Grill Sales', 'income_statement', 'income', 'posting', null, 1, false],
            ['4210', 'Sales Discounts Allowed', 'income_statement', 'income', 'posting', null, 1, false],
            ['4999', 'TOTAL NET REVENUE', 'income_statement', 'income', 'total', '4110..4210', 0, false],

            ['5000', 'COST OF GOODS SOLD', 'income_statement', 'cogs', 'heading', null, 0, false],
            ['5110', 'COGS - Beers & Ciders', 'income_statement', 'cogs', 'posting', null, 1, false],
            ['5120', 'COGS - Spirits & Shots', 'income_statement', 'cogs', 'posting', null, 1, false],
            ['5130', 'COGS - Wines', 'income_statement', 'cogs', 'posting', null, 1, false],
            ['5140', 'COGS - Soft Drinks & Mixers', 'income_statement', 'cogs', 'posting', null, 1, false],
            ['5150', 'COGS - Food & Grill', 'income_statement', 'cogs', 'posting', null, 1, false],
            ['5210', 'Inventory Adjustments & Breakage', 'income_statement', 'cogs', 'posting', null, 1, false],
            ['5220', 'Direct Cost Applied (Clearing)', 'income_statement', 'cogs', 'posting', null, 1, false],
            ['5999', 'TOTAL COST OF SALES', 'income_statement', 'cogs', 'total', '5110..5220', 0, false],

            ['6000', 'OPERATING EXPENSES', 'income_statement', 'expense', 'heading', null, 0, false],
            ['6110', 'Rent & Premises Lease', 'income_statement', 'expense', 'posting', null, 1, true],
            ['6120', 'Electricity & Water Utilities', 'income_statement', 'expense', 'posting', null, 1, true],
            ['6130', 'Staff Salaries & Wages', 'income_statement', 'expense', 'posting', null, 1, true],
            ['6140', 'Cash Till Over / Short Variance', 'income_statement', 'expense', 'posting', null, 1, true],
            ['6150', 'Licenses & Regulatory Fees', 'income_statement', 'expense', 'posting', null, 1, true],
            ['6160', 'Cleaning, Security & General', 'income_statement', 'expense', 'posting', null, 1, true],
            ['6170', 'Kitchen Gas, Charcoal & Consumables', 'income_statement', 'expense', 'posting', null, 1, true],
            ['6999', 'TOTAL OPERATING EXPENSES', 'income_statement', 'expense', 'total', '6110..6170', 0, false],
        ];

        $gl = [];
        foreach ($glRows as [$no, $name, $ib, $cat, $type, $totaling, $indent, $direct]) {
            $gl[$no] = GlAccount::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'no' => $no,
                'name' => $name,
                'income_balance' => $ib,
                'account_category' => $cat,
                'account_type' => $type,
                'totaling' => $totaling,
                'indentation' => $indent,
                'direct_posting' => $direct,
                'blocked' => false,
            ]);
        }

        // Subledger Posting Groups
        $cpgWalkin = CustomerPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'DOMESTIC', 'description' => 'Local Customers / Tabs', 'receivables_account_id' => $gl['1210']->id]);
        $vpgLocal = VendorPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'LOCAL', 'description' => 'Local Suppliers', 'payables_account_id' => $gl['2110']->id]);

        $bpgCash = BankAccountPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'CASH', 'description' => 'Cash Till Drawer', 'gl_bank_account_id' => $gl['1110']->id]);
        $bpgMpesa = BankAccountPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'MPESA', 'description' => 'M-Pesa Clearing', 'gl_bank_account_id' => $gl['1120']->id]);
        $bpgBank = BankAccountPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'BANK', 'description' => 'Commercial Bank', 'gl_bank_account_id' => $gl['1130']->id]);
        $bpgCard = BankAccountPostingGroup::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'CARD', 'description' => 'PDQ Card Clearing', 'gl_bank_account_id' => $gl['1140']->id]);

        // General Posting Setup Matrix
        $productMappings = [
            [$gpBeer, '4110', '5110'],
            [$gpSpirits, '4120', '5120'],
            [$gpWines, '4130', '5130'],
            [$gpSoft, '4140', '5140'],
            [$gpFood, '4150', '5150'],
        ];
        foreach ([$gbWalkin, $gbCorp, $gbVendor, null] as $busGroup) {
            foreach ($productMappings as [$prodGroup, $salesNo, $cogsNo]) {
                GeneralPostingSetup::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'gen_bus_posting_group_id' => $busGroup?->id,
                    'gen_prod_posting_group_id' => $prodGroup->id,
                    'sales_account_id' => $gl[$salesNo]->id,
                    'sales_credit_memo_account_id' => $gl[$salesNo]->id,
                    'sales_line_disc_account_id' => $gl['4210']->id,
                    'purch_account_id' => $gl[$cogsNo]->id,
                    'cogs_account_id' => $gl[$cogsNo]->id,
                    'inventory_adjmt_account_id' => $gl['5210']->id,
                    'direct_cost_applied_account_id' => $gl['5220']->id,
                ]);
            }
        }

        // Inventory Posting Setup Matrix
        foreach ([$locMainBar, $locColdStore] as $loc) {
            InventoryPostingSetup::withoutGlobalScopes()->create(['company_id' => $company->id, 'location_id' => $loc->id, 'inventory_posting_group_id' => $invBar->id, 'inventory_account_id' => $gl['1310']->id]);
            InventoryPostingSetup::withoutGlobalScopes()->create(['company_id' => $company->id, 'location_id' => $loc->id, 'inventory_posting_group_id' => $invSpirits->id, 'inventory_account_id' => $gl['1320']->id]);
            InventoryPostingSetup::withoutGlobalScopes()->create(['company_id' => $company->id, 'location_id' => $loc->id, 'inventory_posting_group_id' => $invKitchen->id, 'inventory_account_id' => $gl['1330']->id]);
        }

        // VAT Posting Setup
        VatPostingSetup::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'vat_bus_posting_group_id' => $vbDom->id,
            'vat_prod_posting_group_id' => $vp16->id,
            'vat_calculation_type' => 'normal_vat',
            'vat_percent' => 16.0000,
            'sales_vat_account_id' => $gl['2210']->id,
            'purchase_vat_account_id' => $gl['2220']->id,
        ]);
        VatPostingSetup::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'vat_bus_posting_group_id' => $vbDom->id,
            'vat_prod_posting_group_id' => $vpExempt->id,
            'vat_calculation_type' => 'normal_vat',
            'vat_percent' => 0.0000,
            'sales_vat_account_id' => $gl['2210']->id,
            'purchase_vat_account_id' => $gl['2220']->id,
        ]);

        // Bank / Till Accounts
        $tillCash = BankAccount::withoutGlobalScopes()->create(['company_id' => $company->id, 'no' => 'TILL-01', 'name' => 'Main Counter Cash Till', 'account_type' => 'cash_till', 'bank_account_posting_group_id' => $bpgCash->id]);
        $mpesaTill = BankAccount::withoutGlobalScopes()->create(['company_id' => $company->id, 'no' => 'MPESA-TILL', 'name' => 'M-Pesa Buy Goods Till 543210', 'account_type' => 'mpesa', 'bank_account_posting_group_id' => $bpgMpesa->id]);
        $kcbBank = BankAccount::withoutGlobalScopes()->create(['company_id' => $company->id, 'no' => 'KCB-MAIN', 'name' => 'KCB Operating Account', 'account_type' => 'bank', 'bank_account_posting_group_id' => $bpgBank->id]);
        BankAccount::withoutGlobalScopes()->create(['company_id' => $company->id, 'no' => 'PDQ-01', 'name' => 'Equity PDQ Card Machine', 'account_type' => 'card_clearing', 'bank_account_posting_group_id' => $bpgCard->id]);

        // General Journal Batch
        GenJournalBatch::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'DEFAULT',
            'description' => 'Default General Journal Batch',
            'no_series_id' => $gjSeries->id,
        ]);

        // Customers & Vendors
        Customer::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'no' => 'WALKIN',
            'name' => 'Walk-in POS Customer',
            'customer_posting_group_id' => $cpgWalkin->id,
            'gen_bus_posting_group_id' => $gbWalkin->id,
            'vat_bus_posting_group_id' => $vbDom->id,
            'is_walkin' => true,
        ]);
        Customer::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'no' => 'C-00001',
            'name' => 'Safaricom Sports Club (Tab)',
            'phone' => '0722000111',
            'customer_posting_group_id' => $cpgWalkin->id,
            'gen_bus_posting_group_id' => $gbCorp->id,
            'vat_bus_posting_group_id' => $vbDom->id,
            'credit_limit' => 50000,
        ]);

        $vendEabl = Vendor::withoutGlobalScopes()->create(['company_id' => $company->id, 'no' => 'V-00001', 'name' => 'East African Breweries Ltd (EABL)', 'phone' => '0711100200', 'vendor_posting_group_id' => $vpgLocal->id, 'gen_bus_posting_group_id' => $gbVendor->id, 'vat_bus_posting_group_id' => $vbDom->id]);
        $vendSpirits = Vendor::withoutGlobalScopes()->create(['company_id' => $company->id, 'no' => 'V-00002', 'name' => 'Nairobi Spirits Distributors', 'phone' => '0722300400', 'vendor_posting_group_id' => $vpgLocal->id, 'gen_bus_posting_group_id' => $gbVendor->id, 'vat_bus_posting_group_id' => $vbDom->id]);
        $vendFood = Vendor::withoutGlobalScopes()->create(['company_id' => $company->id, 'no' => 'V-00003', 'name' => 'Kenya Meat & Fresh Produce Supplies', 'phone' => '0733500600', 'vendor_posting_group_id' => $vpgLocal->id, 'gen_bus_posting_group_id' => $gbVendor->id, 'vat_bus_posting_group_id' => $vbDom->id]);

        // Categories & Items
        $catBeer = ItemCategory::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'BEERS', 'name' => 'Beers & Ciders', 'sort_order' => 1]);
        $catSpirits = ItemCategory::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'SPIRITS', 'name' => 'Spirits & Shots', 'sort_order' => 2]);
        $catWines = ItemCategory::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'WINES', 'name' => 'Wines', 'sort_order' => 3]);
        $catSoft = ItemCategory::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'SOFT', 'name' => 'Soft Drinks & Mixers', 'sort_order' => 4]);
        $catFood = ItemCategory::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'FOOD', 'name' => 'Food & Grill', 'sort_order' => 6]);
        $catRaw = ItemCategory::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'RAW_KITCHEN', 'name' => 'Raw Kitchen Ingredients', 'sort_order' => 7]);

        $itemDefs = [
            ['ITM-1001', 'Tusker Lager 500ml', $catBeer, 'BTL', 165, 250, $invBar, $gpBeer, 50],
            ['ITM-1002', 'White Cap Lager 500ml', $catBeer, 'BTL', 170, 260, $invBar, $gpBeer, 40],
            ['ITM-1003', 'Guinness Foreign Extra 500ml', $catBeer, 'BTL', 180, 280, $invBar, $gpBeer, 40],
            ['ITM-1004', 'Tusker Lite 330ml', $catBeer, 'BTL', 150, 250, $invBar, $gpBeer, 35],
            ['ITM-1005', 'Savanna Dry Cider 330ml', $catBeer, 'BTL', 200, 320, $invBar, $gpBeer, 30],
            ['ITM-2001', 'Jameson Irish Whiskey 750ml', $catSpirits, 'BTL', 2100, 3600, $invSpirits, $gpSpirits, 10],
            ['ITM-2002', 'Johnnie Walker Black Label 750ml', $catSpirits, 'BTL', 2900, 4800, $invSpirits, $gpSpirits, 8],
            ['ITM-2003', 'Gilbeys London Dry Gin 750ml', $catSpirits, 'BTL', 1350, 2400, $invSpirits, $gpSpirits, 12],
            ['ITM-2004', 'Smirnoff Red Vodka 750ml', $catSpirits, 'BTL', 1200, 2200, $invSpirits, $gpSpirits, 12],
            ['ITM-2005', 'Captain Morgan Spiced Gold 750ml', $catSpirits, 'BTL', 1300, 2400, $invSpirits, $gpSpirits, 10],
            ['ITM-3001', 'Four Cousins Sweet Red 750ml', $catWines, 'BTL', 850, 1600, $invBar, $gpWines, 15],
            ['ITM-3002', 'Nederburg Cabernet Sauvignon', $catWines, 'BTL', 1150, 2100, $invBar, $gpWines, 10],
            ['ITM-4001', 'Coca-Cola 300ml', $catSoft, 'BTL', 45, 100, $invBar, $gpSoft, 60],
            ['ITM-4002', 'Keringet Still Water 500ml', $catSoft, 'BTL', 35, 100, $invBar, $gpSoft, 60],
            ['ITM-4003', 'Schweppes Tonic Water 300ml', $catSoft, 'BTL', 55, 120, $invBar, $gpSoft, 40],
            ['ITM-6001', 'Mbuzi Nyama Choma (1/2 Kg)', $catFood, 'PORTION', 520, 950, $invKitchen, $gpFood, 10],
            ['ITM-6002', 'BBQ Chicken Wings (6 pcs)', $catFood, 'PLATE', 340, 650, $invKitchen, $gpFood, 12],
            ['ITM-6003', 'Chips Masala', $catFood, 'PLATE', 140, 350, $invKitchen, $gpFood, 15],
            ['ITM-6004', 'Plain Fries (Chips)', $catFood, 'PLATE', 100, 250, $invKitchen, $gpFood, 15],
            ['ITM-6005', 'Beef Samosas (Pair)', $catFood, 'PAIR', 90, 200, $invKitchen, $gpFood, 20],
            ['ITM-6006', 'Wet Fry Tilapia & Ugali', $catFood, 'PLATE', 500, 950, $invKitchen, $gpFood, 8],
            ['ITM-6007', 'Grilled Pork Chops', $catFood, 'PLATE', 480, 900, $invKitchen, $gpFood, 10],
            ['ITM-6008', 'Mutura & Kachumbari Platter', $catFood, 'PLATE', 180, 400, $invKitchen, $gpFood, 12],
        ];

        $items = [];
        foreach ($itemDefs as [$no, $name, $cat, $uom, $cost, $price, $invGrp, $genProd, $reorder]) {
            $item = Item::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'no' => $no,
                'name' => $name,
                'item_category_id' => $cat->id,
                'item_type' => 'inventory',
                'base_unit_of_measure' => $uom,
                'costing_method' => 'fifo',
                'unit_cost' => $cost,
                'unit_price' => $price,
                'inventory_posting_group_id' => $invGrp->id,
                'gen_prod_posting_group_id' => $genProd->id,
                'vat_prod_posting_group_id' => $vp16->id,
                'reorder_point' => $reorder,
                'is_pos_visible' => true,
            ]);
            $items[$no] = $item;

            ItemUnitOfMeasure::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'item_id' => $item->id,
                'code' => $uom,
                'qty_per_unit_of_measure' => 1,
                'selling_price' => $price,
            ]);

            if ($cat->code === 'BEERS') {
                ItemUnitOfMeasure::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'item_id' => $item->id,
                    'code' => 'CRATE-25',
                    'qty_per_unit_of_measure' => 25,
                    'selling_price' => $price * 25,
                ]);
            } elseif ($cat->code === 'SPIRITS') {
                ItemUnitOfMeasure::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'item_id' => $item->id,
                    'code' => 'TOT-30ML',
                    'qty_per_unit_of_measure' => 0.04, // 25 tots per 750ml bottle
                    'selling_price' => round(($price / 25) * 1.4, -1),
                ]);
            } elseif ($no === 'ITM-6001') {
                ItemUnitOfMeasure::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'item_id' => $item->id,
                    'code' => '1KG',
                    'qty_per_unit_of_measure' => 2,
                    'selling_price' => 1800,
                ]);
            }
        }

        // Raw Kitchen Ingredients (Store / Recipe Only — hidden from POS Terminal!)
        $rawDefs = [
            ['RAW-1001', 'Maize Flour (Unga)', 'KG', 95, 24, 'BALE-24KG', 24],
            ['RAW-1002', 'Vegetable Cooking Oil', 'LTR', 260, 10, 'JERRY-20L', 20],
            ['RAW-1003', 'Raw Goat Meat (Mbuzi)', 'KG', 680, 10, null, null],
        ];
        foreach ($rawDefs as [$no, $name, $uom, $cost, $reorder, $packCode, $packQty]) {
            $raw = Item::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'no' => $no,
                'name' => $name,
                'item_category_id' => $catRaw->id,
                'item_type' => 'inventory',
                'base_unit_of_measure' => $uom,
                'costing_method' => 'fifo',
                'unit_cost' => $cost,
                'unit_price' => 0,
                'inventory_posting_group_id' => $invKitchen->id,
                'gen_prod_posting_group_id' => $gpFood->id,
                'vat_prod_posting_group_id' => $vp16->id,
                'reorder_point' => $reorder,
                'is_pos_visible' => false,
            ]);
            $items[$no] = $raw;

            ItemUnitOfMeasure::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'item_id' => $raw->id,
                'code' => $uom,
                'qty_per_unit_of_measure' => 1,
                'selling_price' => 0,
            ]);
            if ($packCode && $packQty) {
                ItemUnitOfMeasure::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'item_id' => $raw->id,
                    'code' => $packCode,
                    'qty_per_unit_of_measure' => $packQty,
                    'selling_price' => 0,
                ]);
            }
        }

        // Phase 2: Cocktail / Tot Recipe Items (created before historical POS sales)
        $catCocktails = ItemCategory::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => 'COCKTAILS', 'name' => 'Cocktails & Pours', 'sort_order' => 5]);

        $jamesonCoke = Item::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'no' => 'ITM-5001',
            'name' => 'Jameson & Coke (30ml Single)',
            'item_category_id' => $catCocktails->id,
            'item_type' => 'service',
            'base_unit_of_measure' => 'GLASS',
            'costing_method' => 'standard',
            'unit_cost' => 129,
            'unit_price' => 350,
            'gen_prod_posting_group_id' => $gpSpirits->id,
            'vat_prod_posting_group_id' => $vp16->id,
            'is_pos_visible' => true,
        ]);
        $items['ITM-5001'] = $jamesonCoke;
        $r1 = ItemRecipe::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'item_id' => $jamesonCoke->id,
            'name' => 'Jameson & Coke Pour',
            'yield_quantity' => 1,
            'is_active' => true,
            'notes' => '1x 30ml Jameson tot (0.04 of 750ml bottle) + 1x Coca-Cola 300ml',
        ]);
        ItemRecipeLine::withoutGlobalScopes()->create(['company_id' => $company->id, 'item_recipe_id' => $r1->id, 'ingredient_item_id' => $items['ITM-2001']->id, 'quantity' => 0.04, 'unit_label' => '30ml (0.04 BTL)']);
        ItemRecipeLine::withoutGlobalScopes()->create(['company_id' => $company->id, 'item_recipe_id' => $r1->id, 'ingredient_item_id' => $items['ITM-4001']->id, 'quantity' => 1, 'unit_label' => 'BTL']);

        $gilbeysTonic = Item::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'no' => 'ITM-5002',
            'name' => 'Gilbeys G&T (30ml Single)',
            'item_category_id' => $catCocktails->id,
            'item_type' => 'service',
            'base_unit_of_measure' => 'GLASS',
            'costing_method' => 'standard',
            'unit_cost' => 109,
            'unit_price' => 300,
            'gen_prod_posting_group_id' => $gpSpirits->id,
            'vat_prod_posting_group_id' => $vp16->id,
            'is_pos_visible' => true,
        ]);
        $items['ITM-5002'] = $gilbeysTonic;
        $r2 = ItemRecipe::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'item_id' => $gilbeysTonic->id,
            'name' => 'Gilbeys & Tonic Pour',
            'yield_quantity' => 1,
            'is_active' => true,
            'notes' => '1x 30ml Gilbeys tot (0.04 of 750ml bottle) + 1x Schweppes Tonic 300ml',
        ]);
        ItemRecipeLine::withoutGlobalScopes()->create(['company_id' => $company->id, 'item_recipe_id' => $r2->id, 'ingredient_item_id' => $items['ITM-2003']->id, 'quantity' => 0.04, 'unit_label' => '30ml (0.04 BTL)']);
        ItemRecipeLine::withoutGlobalScopes()->create(['company_id' => $company->id, 'item_recipe_id' => $r2->id, 'ingredient_item_id' => $items['ITM-4003']->id, 'quantity' => 1, 'unit_label' => 'BTL']);

        // Post real balanced sample transactions via the actual Posting Engines!
        $glPosting = app(GlPostingService::class);
        $itemPosting = app(ItemPostingService::class);
        $shiftService = app(ShiftService::class);
        $checkoutService = app(PosCheckoutService::class);

        app(CompanyContext::class)->forCompany($company, function () use (
            $company,
            $admin,
            $owner,
            $cashier,
            $glPosting,
            $itemPosting,
            $shiftService,
            $checkoutService,
            $gl,
            $items,
            $locMainBar,
            $vendEabl,
            $vendSpirits,
            $vendFood,
            $gbVendor,
            $tillCash,
            $kcbBank,
            $dimSetMain
        ): void {
            $today = Carbon::today();
            $openingDate = $today->copy()->subDays(28);

            // 1. Opening Capital Injection into KCB Bank & Bar Equipment
            $glPosting->postBatch($company, [
                ['gl_account_id' => $gl['1130']->id, 'description' => 'Opening Capital Deposit (KCB)', 'debit_amount' => 850000, 'credit_amount' => 0, 'subledger_type' => 'bank_account', 'subledger_id' => $kcbBank->id, 'dimension_set_id' => $dimSetMain?->id],
                ['gl_account_id' => $gl['1500']->id, 'description' => 'Bar Counters, Fridges & Furniture', 'debit_amount' => 450000, 'credit_amount' => 0, 'dimension_set_id' => $dimSetMain?->id],
                ['gl_account_id' => $gl['3100']->id, 'description' => 'Owner Initial Share Capital', 'debit_amount' => 0, 'credit_amount' => 1300000, 'dimension_set_id' => $dimSetMain?->id],
            ], ['posting_date' => $openingDate, 'document_no' => 'GJ-OPEN-001', 'source_code' => 'GENJNL', 'journal_batch_name' => 'DEFAULT'], $admin);

            // 2. Opening Stock Purchases (creates real ILE + Value Entries + Vendor Ledger + G/L-ILE relations)
            $purchases = [
                ['ITM-1001', 200, 165, $vendEabl, 'PI-00001'],
                ['ITM-1002', 140, 170, $vendEabl, 'PI-00001'],
                ['ITM-1003', 120, 180, $vendEabl, 'PI-00001'],
                ['ITM-1004', 90, 150, $vendEabl, 'PI-00001'],
                ['ITM-1005', 80, 200, $vendEabl, 'PI-00001'],
                ['ITM-2001', 24, 2100, $vendSpirits, 'PI-00002'],
                ['ITM-2002', 16, 2900, $vendSpirits, 'PI-00002'],
                ['ITM-2003', 24, 1350, $vendSpirits, 'PI-00002'],
                ['ITM-2004', 20, 1200, $vendSpirits, 'PI-00002'],
                ['ITM-2005', 16, 1300, $vendSpirits, 'PI-00002'],
                ['ITM-3001', 30, 850, $vendSpirits, 'PI-00002'],
                ['ITM-3002', 20, 1150, $vendSpirits, 'PI-00002'],
                ['ITM-4001', 180, 45, $vendEabl, 'PI-00003'],
                ['ITM-4002', 150, 35, $vendEabl, 'PI-00003'],
                ['ITM-4003', 120, 55, $vendEabl, 'PI-00003'],
                ['ITM-6001', 50, 520, $vendFood, 'PI-00004'],
                ['ITM-6002', 45, 340, $vendFood, 'PI-00004'],
                ['ITM-6003', 60, 140, $vendFood, 'PI-00004'],
                ['ITM-6004', 60, 100, $vendFood, 'PI-00004'],
                ['ITM-6005', 80, 90, $vendFood, 'PI-00004'],
                ['ITM-6006', 30, 500, $vendFood, 'PI-00004'],
                ['ITM-6007', 35, 480, $vendFood, 'PI-00004'],
                ['ITM-6008', 45, 180, $vendFood, 'PI-00004'],
                ['RAW-1001', 48, 95, $vendFood, 'PI-00004'],
                ['RAW-1002', 20, 260, $vendFood, 'PI-00004'],
                ['RAW-1003', 25, 680, $vendFood, 'PI-00004'],
            ];

            foreach ($purchases as [$itemNo, $qty, $cost, $vendor, $docNo]) {
                $itemPosting->postItemMovement($company, [
                    'item_id' => $items[$itemNo]->id,
                    'location_id' => $locMainBar->id,
                    'entry_type' => 'purchase',
                    'quantity' => $qty,
                    'unit_cost' => $cost,
                    'posting_date' => $today->copy()->subDays(26),
                    'document_type' => 'Purchase Invoice',
                    'document_no' => $docNo,
                    'vendor_id' => $vendor->id,
                    'gen_bus_posting_group_id' => $gbVendor->id,
                    'dimension_set_id' => $dimSetMain?->id,
                ], $admin);
            }

            // 3. Rich 24-Day Historical POS Shifts & Sales (for Power BI Studio & Q&A)
            $shiftPlans = [
                [
                    'user' => $cashier,
                    'days_ago' => 21,
                    'float' => 5000,
                    'variance' => 0,
                    'sales' => [
                        [21, 18, [['ITM-1001', 18], ['ITM-4001', 10], ['ITM-6001', 4], ['ITM-6003', 5]], [['driver_code' => 'mpesa_manual', 'ref' => 'SLK21AAA01']]],
                        [20, 20, [['ITM-1002', 12], ['ITM-2001', 2], ['ITM-6002', 5]], [['driver_code' => 'cash']]],
                        [19, 21, [['ITM-1003', 14], ['ITM-5001', 6], ['ITM-6005', 8]], [['driver_code' => 'card', 'ref' => 'PDQ-1001']]],
                        [18, 22, [['ITM-3001', 4], ['ITM-1005', 10], ['ITM-6008', 4]], [['driver_code' => 'mpesa_manual', 'ref' => 'SLK18AAA02']]],
                    ],
                ],
                [
                    'user' => $owner,
                    'days_ago' => 14,
                    'float' => 5000,
                    'variance' => 100, // minor overage
                    'sales' => [
                        [14, 17, [['ITM-1001', 22], ['ITM-1004', 12], ['ITM-6004', 6]], [['driver_code' => 'mpesa_manual', 'ref' => 'SLK14BBB01']]],
                        [13, 19, [['ITM-2002', 2], ['ITM-4003', 8], ['ITM-6006', 3]], [['driver_code' => 'card', 'ref' => 'PDQ-1002']]],
                        [12, 21, [['ITM-2003', 3], ['ITM-5002', 8], ['ITM-6001', 5]], [['driver_code' => 'cash']]],
                        [11, 22, [['ITM-1002', 15], ['ITM-3002', 3], ['ITM-6007', 4]], [['driver_code' => 'mpesa_manual', 'ref' => 'SLK11BBB02']]],
                    ],
                ],
                [
                    'user' => $cashier,
                    'days_ago' => 8,
                    'float' => 5000,
                    'variance' => -150, // minor shortage for variance leaderboard
                    'sales' => [
                        [8, 18, [['ITM-1001', 24], ['ITM-1003', 16], ['ITM-6002', 6]], [['driver_code' => 'cash']]],
                        [7, 20, [['ITM-2001', 2], ['ITM-2004', 2], ['ITM-6003', 7]], [['driver_code' => 'mpesa_manual', 'ref' => 'SLK07CCC01']]],
                        [6, 21, [['ITM-5001', 10], ['ITM-1005', 12], ['ITM-6001', 6]], [['driver_code' => 'split']]],
                        [5, 22, [['ITM-3001', 5], ['ITM-4002', 18], ['ITM-6005', 10]], [['driver_code' => 'mpesa_manual', 'ref' => 'SLK05CCC02']]],
                        [4, 23, [['ITM-2002', 3], ['ITM-1001', 18], ['ITM-6008', 6]], [['driver_code' => 'card', 'ref' => 'PDQ-1003']]],
                    ],
                ],
                [
                    'user' => $cashier,
                    'days_ago' => 3,
                    'float' => 5000,
                    'variance' => 0,
                    'sales' => [
                        [3, 17, [['ITM-1002', 20], ['ITM-4001', 14], ['ITM-6004', 8]], [['driver_code' => 'cash']]],
                        [2, 19, [['ITM-2003', 4], ['ITM-5002', 10], ['ITM-6006', 4]], [['driver_code' => 'mpesa_manual', 'ref' => 'SLK02DDD01']]],
                        [1, 20, [['ITM-1001', 28], ['ITM-2001', 3], ['ITM-6001', 7]], [['driver_code' => 'split']]],
                        [1, 22, [['ITM-1003', 18], ['ITM-2005', 2], ['ITM-6002', 6]], [['driver_code' => 'mpesa_manual', 'ref' => 'SLK01DDD02']]],
                        [0, 18, [['ITM-1004', 16], ['ITM-5001', 8], ['ITM-6003', 6], ['ITM-6007', 4]], [['driver_code' => 'cash']]],
                    ],
                ],
            ];

            foreach ($shiftPlans as $plan) {
                $openAt = $today->copy()->subDays($plan['days_ago'])->setTime(16, 0);
                $shift = $shiftService->openShift($company, $plan['user'], $locMainBar, $tillCash, $plan['float'], $openAt);
                $lastCloseDay = $plan['days_ago'];

                foreach ($plan['sales'] as [$daysAgo, $hour, $lineDefs, $paySpec]) {
                    $lastCloseDay = min($lastCloseDay, $daysAgo);
                    $saleTime = $today->copy()->subDays($daysAgo)->setTime($hour, 15);
                    $cart = [];
                    $gross = 0;

                    foreach ($lineDefs as [$itemNo, $qty]) {
                        $item = $items[$itemNo];
                        $price = (float) $item->unit_price;
                        $cart[] = [
                            'item_id' => $item->id,
                            'quantity' => $qty,
                            'unit_price' => $price,
                        ];
                        $gross += $qty * $price;
                    }

                    $mode = $paySpec[0]['driver_code'];
                    if ($mode === 'split') {
                        $halfCash = round($gross * 0.4, 2);
                        $halfMpesa = round($gross - $halfCash, 2);
                        $payments = [
                            ['driver_code' => 'cash', 'amount' => $halfCash, 'tendered_amount' => $halfCash],
                            ['driver_code' => 'mpesa_manual', 'amount' => $halfMpesa, 'reference_no' => 'SLKSPLIT'.$daysAgo.$hour],
                        ];
                    } else {
                        $payments = [[
                            'driver_code' => $mode,
                            'amount' => $gross,
                            'tendered_amount' => $gross,
                            'reference_no' => $paySpec[0]['ref'] ?? null,
                        ]];
                    }

                    $checkoutService->completeSale($company, $shift, $cart, $payments, $plan['user'], [
                        'posting_date' => $saleTime->copy()->startOfDay(),
                        'completed_at' => $saleTime,
                    ]);
                }

                $totals = $shiftService->computeShiftTotals($company, $shift);
                $counted = (float) $totals['expected_cash'] + $plan['variance'];
                $closeAt = $today->copy()->subDays($lastCloseDay)->setTime(23, 45);
                $shiftService->closeShift($company, $shift, $counted, $plan['user'], 'Historical demo shift', $closeAt);
            }

            // 4. Sample Breakage / Wastage Entry
            $itemPosting->postItemMovement($company, [
                'item_id' => $items['ITM-1003']->id,
                'location_id' => $locMainBar->id,
                'entry_type' => 'negative_adjmt',
                'quantity' => -3,
                'posting_date' => $today->copy()->subDays(6),
                'document_type' => 'Wastage',
                'document_no' => 'WASTAGE-SEED-1',
                'description' => 'Breakage during busy Friday night restock',
            ], $admin);

            // 5. Operating Expenses (Rent & Utilities)
            $glPosting->postBatch($company, [
                ['gl_account_id' => $gl['6110']->id, 'description' => 'Monthly Bar Premises Rent', 'debit_amount' => 65000, 'credit_amount' => 0, 'dimension_set_id' => $dimSetMain?->id],
                ['gl_account_id' => $gl['6120']->id, 'description' => 'Kenya Power Electricity Bill', 'debit_amount' => 14500, 'credit_amount' => 0, 'dimension_set_id' => $dimSetMain?->id],
                ['gl_account_id' => $gl['1130']->id, 'description' => 'Bank Payment - Rent & Power', 'debit_amount' => 0, 'credit_amount' => 79500, 'subledger_type' => 'bank_account', 'subledger_id' => $kcbBank->id, 'dimension_set_id' => $dimSetMain?->id],
            ], ['posting_date' => $today->copy()->subDays(3), 'document_no' => 'GJ-EXP-001', 'source_code' => 'GENJNL', 'journal_batch_name' => 'DEFAULT'], $admin);
        });

        // Phase 2: Bar Floor Tables
        foreach ([
            ['T1', 'Table 1', 'Main Floor', 4],
            ['T2', 'Table 2', 'Main Floor', 4],
            ['T3', 'Table 3', 'Main Floor', 6],
            ['T4', 'Table 4', 'Outdoor Terrace', 4],
            ['VIP-1', 'VIP Booth 1', 'VIP Lounge', 8],
            ['VIP-2', 'VIP Booth 2', 'VIP Lounge', 6],
        ] as [$code, $name, $area, $cap]) {
            PosTable::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'code' => $code,
                'name' => $name,
                'area' => $area,
                'capacity' => $cap,
                'status' => 'available',
                'is_active' => true,
            ]);
        }

        // Advance PI No. Series past seeded demo purchase invoices (POS series already advanced by PosCheckoutService)
        $piSeries = NoSeries::withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'PI')->first();
        if ($piSeries) {
            NoSeriesLine::withoutGlobalScopes()
                ->where('no_series_id', $piSeries->id)
                ->update(['last_no_used' => 'PI-00004', 'last_date_used' => Carbon::today()->toDateString()]);
        }

        // Phase 2: Sample Draft Purchase Order (Ready to Receive in Crate-25 UoM!)
        app(PurchasingService::class)->createPurchaseOrder($company, [
            'vendor_id' => $vendEabl->id,
            'location_id' => $locMainBar->id,
            'order_date' => Carbon::today()->toDateString(),
            'expected_date' => Carbon::today()->addDays(2)->toDateString(),
            'notes' => 'Weekly beer crate restock (sample draft PO ready to receive).',
        ], [
            [
                'item_id' => $items['ITM-1001']->id,
                'unit_of_measure_code' => 'CRATE-25',
                'qty_per_unit_of_measure' => 25,
                'quantity_ordered' => 4,
                'unit_cost' => 4125, // 25 * 165
                'vat_percent' => 16,
            ],
            [
                'item_id' => $items['ITM-1002']->id,
                'unit_of_measure_code' => 'CRATE-25',
                'qty_per_unit_of_measure' => 25,
                'quantity_ordered' => 2,
                'unit_cost' => 4250, // 25 * 170
                'vat_percent' => 16,
            ],
        ], $admin);

        // Sample Posted Petty Cash / Kitchen Market Expense Vouchers
        $expenseService = app(ExpenseVoucherService::class);
        app(CompanyContext::class)->forCompany($company, function () use ($company, $admin, $expenseService, $gl, $tillCash, $mpesaTill): void {
            $expenseService->recordAndPost($company, [
                'posting_date' => Carbon::today()->subDays(3)->toDateString(),
                'category' => 'kitchen_gas',
                'payee' => 'TotalEnergies & Grill Charcoal Supply',
                'description' => 'LPG Cooking Gas 13kg Refill & Charcoal Sack',
                'expense_gl_account_id' => $gl['6170']->id,
                'bank_account_id' => $tillCash->id,
                'amount' => 4200,
                'reference_no' => 'GAS-RCP-104',
            ], $admin);

            $expenseService->recordAndPost($company, [
                'posting_date' => Carbon::today()->subDays(2)->toDateString(),
                'category' => 'kitchen_market',
                'payee' => 'Wakulima Fresh Market',
                'description' => 'Fresh Market Run — Tomatoes, Onions, Dhania & Spices',
                'expense_gl_account_id' => $gl['6170']->id,
                'bank_account_id' => $mpesaTill->id,
                'amount' => 1850,
                'reference_no' => 'MPX-MKT-01',
            ], $admin);
        });
    }

    private function upsertUser(string $name, string $email): User
    {
        return User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );
    }

    private function createRole(Company $company, string $code, string $name, string $desc, bool $isSystem, bool $isSuper): Role
    {
        return Role::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'code' => $code,
            'name' => $name,
            'description' => $desc,
            'is_system' => $isSystem,
            'is_super' => $isSuper,
        ]);
    }

    private function attachUser(Company $company, User $user, Role $role, bool $isDefault = false): void
    {
        DB::table('company_user')->updateOrInsert(
            ['company_id' => $company->id, 'user_id' => $user->id],
            ['is_default' => $isDefault, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
        );

        DB::table('company_user_roles')->updateOrInsert(
            ['company_id' => $company->id, 'user_id' => $user->id, 'role_id' => $role->id],
            ['created_at' => now(), 'updated_at' => now()]
        );
    }

    private function createNoSeries(Company $company, string $code, string $desc, string $prefix): NoSeries
    {
        $series = NoSeries::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'code' => $code,
            'description' => $desc,
            'default_nos' => true,
            'manual_nos' => false,
        ]);

        NoSeriesLine::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'no_series_id' => $series->id,
            'prefix' => $prefix,
            'starting_no' => $prefix.'00001',
            'ending_no' => $prefix.'99999',
            'increment_by' => 1,
            'pad_length' => 5,
        ]);

        return $series;
    }
}
