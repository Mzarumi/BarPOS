<?php

declare(strict_types=1);

namespace App\Modules\Company;

use App\Modules\Core\Contracts\PosModuleContract;

class CompanyModule implements PosModuleContract
{
    public function key(): string
    {
        return 'company';
    }

    public function name(): string
    {
        return 'Companies & Copy Engine';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'company', 'name' => 'Companies Management', 'parent' => null, 'node_type' => 'module', 'description' => 'Business Central-style multi-company management and copy engine.'],
            ['code' => 'company.list', 'name' => 'View Companies List', 'parent' => 'company', 'node_type' => 'action'],
            ['code' => 'company.switch', 'name' => 'Switch Active Company', 'parent' => 'company', 'node_type' => 'action'],
            ['code' => 'company.create', 'name' => 'Create Blank Company', 'parent' => 'company', 'node_type' => 'action'],
            ['code' => 'company.edit', 'name' => 'Edit Company Details', 'parent' => 'company', 'node_type' => 'action'],
            ['code' => 'company.deactivate', 'name' => 'Deactivate Company', 'parent' => 'company', 'node_type' => 'action'],
            ['code' => 'company.delete', 'name' => 'Delete Company', 'parent' => 'company', 'node_type' => 'action'],
            ['code' => 'company.copy', 'name' => 'Copy Company', 'parent' => 'company', 'node_type' => 'submodule'],
            ['code' => 'company.copy.blank', 'name' => 'Copy Blank Shell', 'parent' => 'company.copy', 'node_type' => 'action'],
            ['code' => 'company.copy.setup', 'name' => 'Copy Setup & Master Data Only', 'parent' => 'company.copy', 'node_type' => 'action'],
            ['code' => 'company.copy.full', 'name' => 'Copy Full Data & Ledgers', 'parent' => 'company.copy', 'node_type' => 'action'],
        ];
    }

    public function features(): array
    {
        return [];
    }

    public function register(): void
    {
    }
}
