<?php

declare(strict_types=1);

namespace App\Modules\Pos;

use App\Modules\Core\Contracts\PosModuleContract;

class PosModule implements PosModuleContract
{
    public function key(): string
    {
        return 'pos';
    }

    public function name(): string
    {
        return 'Point of Sale & Shifts';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'pos', 'name' => 'POS Terminal & Operations', 'parent' => null, 'node_type' => 'module', 'description' => 'Sales capture, discounts, voids, refunds, shifts, and table management.'],

            ['code' => 'pos.terminal', 'name' => 'POS Terminal', 'parent' => 'pos', 'node_type' => 'submodule'],
            ['code' => 'pos.terminal.access', 'name' => 'Open POS Terminal', 'parent' => 'pos.terminal', 'node_type' => 'action'],
            ['code' => 'pos.terminal.sell', 'name' => 'Complete Sales', 'parent' => 'pos.terminal', 'node_type' => 'action'],
            ['code' => 'pos.terminal.reprint_receipt', 'name' => 'Reprint Receipt', 'parent' => 'pos.terminal', 'node_type' => 'action'],
            ['code' => 'pos.terminal.open_cash_drawer', 'name' => 'Manual Cash Drawer Kick', 'parent' => 'pos.terminal', 'node_type' => 'action'],

            ['code' => 'pos.sales', 'name' => 'Sales Controls', 'parent' => 'pos', 'node_type' => 'submodule'],
            ['code' => 'pos.sales.discount', 'name' => 'Discounts', 'parent' => 'pos.sales', 'node_type' => 'feature'],
            [
                'code' => 'pos.sales.discount.apply',
                'name' => 'Apply Discount',
                'parent' => 'pos.sales.discount',
                'node_type' => 'action',
                'description' => 'Apply line or receipt discounts up to the configured max percentage.',
                'constraint_schema' => ['max_percent' => ['label' => 'Max Discount %', 'type' => 'number', 'min' => 0, 'max' => 100]],
            ],
            ['code' => 'pos.sales.void', 'name' => 'Voids', 'parent' => 'pos.sales', 'node_type' => 'feature'],
            ['code' => 'pos.sales.void.line', 'name' => 'Void Unpaid Line', 'parent' => 'pos.sales.void', 'node_type' => 'action'],
            ['code' => 'pos.sales.void.receipt', 'name' => 'Void Entire Receipt', 'parent' => 'pos.sales.void', 'node_type' => 'action'],
            ['code' => 'pos.sales.refund', 'name' => 'Refunds', 'parent' => 'pos.sales', 'node_type' => 'feature'],
            ['code' => 'pos.sales.refund.process', 'name' => 'Process Refund / Credit Memo', 'parent' => 'pos.sales.refund', 'node_type' => 'action'],
            ['code' => 'pos.sales.price_override', 'name' => 'Override Selling Price', 'parent' => 'pos.sales', 'node_type' => 'action'],

            ['code' => 'pos.shifts', 'name' => 'Cashier Shifts', 'parent' => 'pos', 'node_type' => 'submodule'],
            ['code' => 'pos.shifts.open', 'name' => 'Open Shift', 'parent' => 'pos.shifts', 'node_type' => 'action'],
            ['code' => 'pos.shifts.close', 'name' => 'Close Shift', 'parent' => 'pos.shifts', 'node_type' => 'action'],
            ['code' => 'pos.shifts.view_expected_cash', 'name' => 'View Expected Cash Before Count', 'parent' => 'pos.shifts', 'node_type' => 'action'],
            ['code' => 'pos.shifts.approve_variance', 'name' => 'Approve Shift Variance', 'parent' => 'pos.shifts', 'node_type' => 'action'],
            ['code' => 'pos.shifts.view_all', 'name' => 'View All Cashiers Shifts', 'parent' => 'pos.shifts', 'node_type' => 'action'],

            ['code' => 'pos.tables', 'name' => 'Table & Waiter Ordering', 'parent' => 'pos', 'node_type' => 'submodule'],
            ['code' => 'pos.tables.manage', 'name' => 'Manage Tables', 'parent' => 'pos.tables', 'node_type' => 'action'],
            ['code' => 'pos.tables.transfer_order', 'name' => 'Transfer Open Table Order', 'parent' => 'pos.tables', 'node_type' => 'action'],
        ];
    }

    public function features(): array
    {
        return [
            [
                'key' => 'table_waiter_service',
                'name' => 'Table & Waiter Ordering',
                'module' => 'pos',
                'description' => 'Manage open table bills, waiter assignment, and order transfers.',
                'default_simple' => false,
                'default_full' => true,
            ],
        ];
    }

    public function register(): void
    {
    }
}
