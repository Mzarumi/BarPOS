<?php

declare(strict_types=1);

namespace App\Modules\Reporting;

use App\Modules\Core\Contracts\PosModuleContract;

class ReportingModule implements PosModuleContract
{
    public function key(): string
    {
        return 'reporting';
    }

    public function name(): string
    {
        return 'Power BI Analytics & Q&A';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'reporting', 'name' => 'Analytics & Reporting', 'parent' => null, 'node_type' => 'module'],
            ['code' => 'reporting.dashboard', 'name' => 'Executive Dashboard', 'parent' => 'reporting', 'node_type' => 'submodule'],
            ['code' => 'reporting.dashboard.view', 'name' => 'View Dashboard & KPIs', 'parent' => 'reporting.dashboard', 'node_type' => 'action'],
            ['code' => 'reporting.dashboard.profit_margins', 'name' => 'View Profit Margins & COGS', 'parent' => 'reporting.dashboard', 'node_type' => 'action'],
            ['code' => 'reporting.qa', 'name' => 'Natural Language Q&A', 'parent' => 'reporting', 'node_type' => 'submodule'],
            ['code' => 'reporting.qa.ask', 'name' => 'Use Ask Your Business Q&A', 'parent' => 'reporting.qa', 'node_type' => 'action'],
            ['code' => 'reporting.export', 'name' => 'Export Reports', 'parent' => 'reporting', 'node_type' => 'action'],
            ['code' => 'reporting.eod', 'name' => 'End-of-Day Reports', 'parent' => 'reporting', 'node_type' => 'submodule'],
            ['code' => 'reporting.eod.configure', 'name' => 'Configure Automated EOD Email', 'parent' => 'reporting.eod', 'node_type' => 'action'],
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
