<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Modules\Core\Contracts\PosModuleContract;

class IntegrationsModule implements PosModuleContract
{
    public function key(): string
    {
        return 'integrations';
    }

    public function name(): string
    {
        return 'External Integrations';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'integrations', 'name' => 'Integrations', 'parent' => null, 'node_type' => 'module'],
            ['code' => 'integrations.mpesa', 'name' => 'M-Pesa Daraja', 'parent' => 'integrations', 'node_type' => 'submodule'],
            ['code' => 'integrations.mpesa.configure', 'name' => 'Configure Daraja API Keys', 'parent' => 'integrations.mpesa', 'node_type' => 'action'],
            ['code' => 'integrations.etims', 'name' => 'KRA eTIMS', 'parent' => 'integrations', 'node_type' => 'submodule'],
            ['code' => 'integrations.etims.configure', 'name' => 'Configure eTIMS Integration', 'parent' => 'integrations.etims', 'node_type' => 'action'],
            ['code' => 'integrations.printers', 'name' => 'Thermal Printers', 'parent' => 'integrations', 'node_type' => 'submodule'],
            ['code' => 'integrations.printers.configure', 'name' => 'Configure ESC/POS Printers', 'parent' => 'integrations.printers', 'node_type' => 'action'],
        ];
    }

    public function features(): array
    {
        return [
            [
                'key' => 'mpesa_daraja',
                'name' => 'M-Pesa Daraja Automation',
                'module' => 'integrations',
                'description' => 'Automated STK Push & C2B callbacks. Manual M-Pesa reference logging works even when OFF.',
                'default_simple' => false,
                'default_full' => false,
            ],
            [
                'key' => 'kra_etims',
                'name' => 'KRA eTIMS Tax Transmission',
                'module' => 'integrations',
                'description' => 'Transmit eligible receipts to Kenya Revenue Authority eTIMS.',
                'default_simple' => false,
                'default_full' => false,
            ],
        ];
    }

    public function register(): void
    {
    }
}
