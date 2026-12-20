<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Modules\Core\Contracts\PosModuleContract;

class InventoryModule implements PosModuleContract
{
    public function key(): string
    {
        return 'inventory';
    }

    public function name(): string
    {
        return 'Inventory, ILE & Value Entries';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'inventory', 'name' => 'Inventory & Stock', 'parent' => null, 'node_type' => 'module', 'description' => 'Items, Unit Conversions, Item Ledger Entries, Value Entries, and Stock Adjustments.'],

            ['code' => 'inventory.items', 'name' => 'Product Catalogue', 'parent' => 'inventory', 'node_type' => 'submodule'],
            ['code' => 'inventory.items.view', 'name' => 'View Items', 'parent' => 'inventory.items', 'node_type' => 'action'],
            ['code' => 'inventory.items.create', 'name' => 'Create Items', 'parent' => 'inventory.items', 'node_type' => 'action'],
            ['code' => 'inventory.items.edit', 'name' => 'Edit Item Details', 'parent' => 'inventory.items', 'node_type' => 'action'],
            ['code' => 'inventory.items.edit_cost', 'name' => 'View & Edit Unit Cost', 'parent' => 'inventory.items', 'node_type' => 'action'],
            ['code' => 'inventory.items.edit_price', 'name' => 'Edit Selling Price', 'parent' => 'inventory.items', 'node_type' => 'action'],
            ['code' => 'inventory.items.block', 'name' => 'Block / Unblock Items', 'parent' => 'inventory.items', 'node_type' => 'action'],

            ['code' => 'inventory.ledger', 'name' => 'Item & Value Ledgers', 'parent' => 'inventory', 'node_type' => 'submodule'],
            ['code' => 'inventory.ledger.view', 'name' => 'View Item Ledger Entries', 'parent' => 'inventory.ledger', 'node_type' => 'action'],
            ['code' => 'inventory.ledger.value_entries.view', 'name' => 'View Value Entries & FIFO Cost', 'parent' => 'inventory.ledger', 'node_type' => 'action'],

            ['code' => 'inventory.adjustments', 'name' => 'Stock Movements & Adjustments', 'parent' => 'inventory', 'node_type' => 'submodule'],
            ['code' => 'inventory.adjustments.positive', 'name' => 'Post Positive Adjustment', 'parent' => 'inventory.adjustments', 'node_type' => 'action'],
            ['code' => 'inventory.adjustments.negative', 'name' => 'Post Negative Adjustment', 'parent' => 'inventory.adjustments', 'node_type' => 'action'],
            ['code' => 'inventory.adjustments.wastage', 'name' => 'Record Breakage / Wastage', 'parent' => 'inventory.adjustments', 'node_type' => 'action'],
            ['code' => 'inventory.adjustments.transfer', 'name' => 'Transfer Between Locations', 'parent' => 'inventory.adjustments', 'node_type' => 'action'],
            ['code' => 'inventory.adjustments.stocktake_approve', 'name' => 'Approve Stocktake Variance', 'parent' => 'inventory.adjustments', 'node_type' => 'action'],

            ['code' => 'inventory.recipes', 'name' => 'Spirits Tots & Cocktail Recipes', 'parent' => 'inventory', 'node_type' => 'submodule'],
            ['code' => 'inventory.recipes.view', 'name' => 'View Recipes', 'parent' => 'inventory.recipes', 'node_type' => 'action'],
            ['code' => 'inventory.recipes.manage', 'name' => 'Create / Edit Recipes', 'parent' => 'inventory.recipes', 'node_type' => 'action'],
        ];
    }

    public function features(): array
    {
        return [
            [
                'key' => 'pack_unit_conversion',
                'name' => 'Pack / Crate-to-Bottle Conversions',
                'module' => 'inventory',
                'description' => 'Purchase in crates or cartons and automatically convert into sellable individual bottles.',
                'default_simple' => false,
                'default_full' => true,
            ],
            [
                'key' => 'recipes_tots_pours',
                'name' => 'Spirit Tots & Cocktail Recipes',
                'module' => 'inventory',
                'description' => 'Deduct standard 30ml/60ml pours and cocktail ingredients from bottle stock on every sale.',
                'default_simple' => false,
                'default_full' => true,
            ],
        ];
    }

    public function register(): void
    {
    }
}
