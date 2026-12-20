<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Modules\Core\Contracts\PosModuleContract;

class PaymentsModule implements PosModuleContract
{
    public function key(): string
    {
        return 'payments';
    }

    public function name(): string
    {
        return 'Payments & Tender Types';
    }

    public function permissions(): array
    {
        return [
            ['code' => 'payments', 'name' => 'Payments', 'parent' => null, 'node_type' => 'module'],
            ['code' => 'payments.cash', 'name' => 'Accept Cash', 'parent' => 'payments', 'node_type' => 'action'],
            ['code' => 'payments.mpesa', 'name' => 'M-Pesa Payments', 'parent' => 'payments', 'node_type' => 'submodule'],
            ['code' => 'payments.mpesa.manual', 'name' => 'Record Manual M-Pesa Reference', 'parent' => 'payments.mpesa', 'node_type' => 'action'],
            ['code' => 'payments.mpesa.stk', 'name' => 'Trigger Automated STK Push', 'parent' => 'payments.mpesa', 'node_type' => 'action'],
            ['code' => 'payments.card', 'name' => 'Accept Card / Bank Transfer', 'parent' => 'payments', 'node_type' => 'action'],
            ['code' => 'payments.split', 'name' => 'Split Bill Payments', 'parent' => 'payments', 'node_type' => 'action'],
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
