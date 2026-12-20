<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Pos\Models\PosSale;
use Illuminate\View\View;

class PosReceiptController extends Controller
{
    public function __invoke(PosSale $sale, CompanyContext $companyContext): View
    {
        $company = $companyContext->current();
        abort_unless($sale->company_id === $company->id, 404);

        $sale->load(['lines', 'payments.bankAccount', 'payments.customer', 'cashier', 'table', 'location']);

        return view('pos.receipt-80mm', [
            'company' => $company,
            'sale' => $sale,
        ]);
    }
}
