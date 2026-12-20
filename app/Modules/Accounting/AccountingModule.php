<?php

declare(strict_types=1);

namespace App\Modules\Accounting;

use App\Modules\Core\Contracts\PosModuleContract;

class AccountingModule implements PosModuleContract
{
    public function key(): string
    {
        return 'accounting';
    }

    public function name(): string
    {
        return 'ERP Accounting';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'accounting', 'name' => 'Accounting & Finance', 'parent' => null, 'node_type' => 'module', 'description' => 'Chart of Accounts, Posting Groups, General Ledger, Subledgers, and Financial Statements.'],

            ['code' => 'accounting.coa', 'name' => 'Chart of Accounts', 'parent' => 'accounting', 'node_type' => 'submodule'],
            ['code' => 'accounting.coa.view', 'name' => 'View Chart of Accounts', 'parent' => 'accounting.coa', 'node_type' => 'action'],
            ['code' => 'accounting.coa.create', 'name' => 'Create G/L Account', 'parent' => 'accounting.coa', 'node_type' => 'action'],
            ['code' => 'accounting.coa.edit', 'name' => 'Edit G/L Account', 'parent' => 'accounting.coa', 'node_type' => 'action'],
            ['code' => 'accounting.coa.block', 'name' => 'Block / Unblock G/L Account', 'parent' => 'accounting.coa', 'node_type' => 'action'],
            ['code' => 'accounting.coa.delete', 'name' => 'Delete Unused G/L Account', 'parent' => 'accounting.coa', 'node_type' => 'action'],

            ['code' => 'accounting.gl', 'name' => 'General Ledger', 'parent' => 'accounting', 'node_type' => 'submodule'],
            ['code' => 'accounting.gl.entries', 'name' => 'G/L Entries & Registers', 'parent' => 'accounting.gl', 'node_type' => 'feature'],
            ['code' => 'accounting.gl.entries.view', 'name' => 'View G/L Entries & Registers', 'parent' => 'accounting.gl.entries', 'node_type' => 'action'],
            ['code' => 'accounting.gl.entries.export', 'name' => 'Export G/L Entries', 'parent' => 'accounting.gl.entries', 'node_type' => 'action'],
            ['code' => 'accounting.gl.entries.reverse', 'name' => 'Reverse G/L Register', 'parent' => 'accounting.gl.entries', 'node_type' => 'action'],
            ['code' => 'accounting.gl.entries.navigate', 'name' => 'Find Entries (Drill-through)', 'parent' => 'accounting.gl.entries', 'node_type' => 'action'],

            ['code' => 'accounting.gl.journals', 'name' => 'General Journals', 'parent' => 'accounting.gl', 'node_type' => 'feature'],
            ['code' => 'accounting.gl.journals.view', 'name' => 'View General Journals', 'parent' => 'accounting.gl.journals', 'node_type' => 'action'],
            ['code' => 'accounting.gl.journals.create', 'name' => 'Create Journal Lines', 'parent' => 'accounting.gl.journals', 'node_type' => 'action'],
            ['code' => 'accounting.gl.journals.edit', 'name' => 'Edit Journal Lines', 'parent' => 'accounting.gl.journals', 'node_type' => 'action'],
            ['code' => 'accounting.gl.journals.post', 'name' => 'Post General Journal', 'parent' => 'accounting.gl.journals', 'node_type' => 'action'],
            ['code' => 'accounting.gl.journals.post_backdated', 'name' => 'Post Backdated Entries', 'parent' => 'accounting.gl.journals', 'node_type' => 'action'],
            ['code' => 'accounting.gl.journals.delete', 'name' => 'Delete Journal Lines', 'parent' => 'accounting.gl.journals', 'node_type' => 'action'],

            ['code' => 'accounting.posting_groups', 'name' => 'Posting Groups & Setup Matrices', 'parent' => 'accounting', 'node_type' => 'submodule'],
            ['code' => 'accounting.posting_groups.view', 'name' => 'View Posting Setup', 'parent' => 'accounting.posting_groups', 'node_type' => 'action'],
            ['code' => 'accounting.posting_groups.configure', 'name' => 'Configure Posting Groups & Matrix', 'parent' => 'accounting.posting_groups', 'node_type' => 'action'],

            ['code' => 'accounting.periods', 'name' => 'Accounting Periods', 'parent' => 'accounting', 'node_type' => 'submodule'],
            ['code' => 'accounting.periods.view', 'name' => 'View Periods', 'parent' => 'accounting.periods', 'node_type' => 'action'],
            ['code' => 'accounting.periods.open', 'name' => 'Create / Open Period', 'parent' => 'accounting.periods', 'node_type' => 'action'],
            ['code' => 'accounting.periods.close', 'name' => 'Close / Lock Period', 'parent' => 'accounting.periods', 'node_type' => 'action'],
            ['code' => 'accounting.periods.reopen', 'name' => 'Reopen Locked Period', 'parent' => 'accounting.periods', 'node_type' => 'action'],

            ['code' => 'accounting.bank_accounts', 'name' => 'Cash, Tills & Bank Accounts', 'parent' => 'accounting', 'node_type' => 'submodule'],
            ['code' => 'accounting.bank_accounts.view', 'name' => 'View Bank/Till Accounts', 'parent' => 'accounting.bank_accounts', 'node_type' => 'action'],
            ['code' => 'accounting.bank_accounts.manage', 'name' => 'Manage Bank/Till Accounts', 'parent' => 'accounting.bank_accounts', 'node_type' => 'action'],
            ['code' => 'accounting.bank_accounts.ledger.view', 'name' => 'View Bank Ledger Entries', 'parent' => 'accounting.bank_accounts', 'node_type' => 'action'],

            ['code' => 'accounting.reports', 'name' => 'Financial Statements', 'parent' => 'accounting', 'node_type' => 'submodule'],
            ['code' => 'accounting.reports.trial_balance', 'name' => 'Trial Balance', 'parent' => 'accounting.reports', 'node_type' => 'action'],
            ['code' => 'accounting.reports.income_statement', 'name' => 'Income Statement (P&L)', 'parent' => 'accounting.reports', 'node_type' => 'action'],
            ['code' => 'accounting.reports.balance_sheet', 'name' => 'Balance Sheet', 'parent' => 'accounting.reports', 'node_type' => 'action'],
            ['code' => 'accounting.reports.vat_return', 'name' => 'VAT Ledger & Return', 'parent' => 'accounting.reports', 'node_type' => 'action'],

            ['code' => 'accounting.expenses', 'name' => 'Petty Cash & Market Expenses', 'parent' => 'accounting', 'node_type' => 'submodule'],
            ['code' => 'accounting.expenses.view', 'name' => 'View Expense Vouchers', 'parent' => 'accounting.expenses', 'node_type' => 'action'],
            ['code' => 'accounting.expenses.create', 'name' => 'Record & Post Expense Voucher', 'parent' => 'accounting.expenses', 'node_type' => 'action', 'constraint_schema' => ['max_amount' => 'number']],
            ['code' => 'accounting.expenses.reverse', 'name' => 'Reverse Expense Voucher', 'parent' => 'accounting.expenses', 'node_type' => 'action'],
        ];
    }

    public function features(): array
    {
        return [
            [
                'key' => 'advanced_accounting_ui',
                'name' => 'Advanced Accounting UI',
                'module' => 'accounting',
                'description' => 'Show manual General Journals, Posting Setup Matrices, and full G/L Register reversal screens. Auto-accounting runs silently even when OFF.',
                'default_simple' => false,
                'default_full' => true,
            ],
            [
                'key' => 'credit_tabs_ar',
                'name' => 'Customer Credit Tabs (A/R)',
                'module' => 'accounting',
                'description' => 'Allow corporate or VIP bar tabs to be posted on credit to Customer Ledger Entries.',
                'default_simple' => false,
                'default_full' => true,
            ],
        ];
    }

    public function register(): void
    {
    }
}
