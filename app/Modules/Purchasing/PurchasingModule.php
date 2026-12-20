<?php

declare(strict_types=1);

namespace App\Modules\Purchasing;

use App\Modules\Core\Contracts\PosModuleContract;

class PurchasingModule implements PosModuleContract
{
    public function key(): string
    {
        return 'purchasing';
    }

    public function name(): string
    {
        return 'Purchasing & Suppliers';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'purchasing', 'name' => 'Purchasing & Suppliers', 'parent' => null, 'node_type' => 'module'],
            ['code' => 'purchasing.vendors', 'name' => 'Suppliers', 'parent' => 'purchasing', 'node_type' => 'submodule'],
            ['code' => 'purchasing.vendors.view', 'name' => 'View Suppliers', 'parent' => 'purchasing.vendors', 'node_type' => 'action'],
            ['code' => 'purchasing.vendors.manage', 'name' => 'Create / Edit Suppliers', 'parent' => 'purchasing.vendors', 'node_type' => 'action'],
            ['code' => 'purchasing.orders', 'name' => 'Purchase Orders', 'parent' => 'purchasing', 'node_type' => 'submodule'],
            ['code' => 'purchasing.orders.create', 'name' => 'Create Purchase Order', 'parent' => 'purchasing.orders', 'node_type' => 'action'],
            ['code' => 'purchasing.orders.receive', 'name' => 'Receive Stock Against PO', 'parent' => 'purchasing.orders', 'node_type' => 'action'],
            ['code' => 'purchasing.invoices', 'name' => 'Purchase Invoices', 'parent' => 'purchasing', 'node_type' => 'submodule'],
            ['code' => 'purchasing.invoices.post', 'name' => 'Post Purchase Invoice', 'parent' => 'purchasing.invoices', 'node_type' => 'action'],
        ];
    }

    public function features(): array
    {
        return [
            [
                'key' => 'purchasing_suppliers',
                'name' => 'Purchasing & Suppliers',
                'module' => 'purchasing',
                'description' => 'Supplier master, purchase orders, goods receipt, and A/P invoices.',
                'default_simple' => false,
                'default_full' => true,
            ],
        ];
    }

    public function register(): void
    {
    }
}
