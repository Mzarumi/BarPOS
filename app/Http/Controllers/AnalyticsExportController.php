<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Company\Services\CompanyContext;
use App\Modules\Reporting\Services\AnalyticsService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AnalyticsExportController extends Controller
{
    public function salesCsv(Request $request, CompanyContext $companyContext, AnalyticsService $analytics): Response
    {
        $company = $companyContext->current();
        $filters = $request->only(['range', 'from', 'to', 'category_id', 'payment_method', 'location_id', 'cashier_id']);
        $csv = $analytics->exportSalesCsv($company, $filters);

        $filename = strtolower($company->code).'-sales-'.now()->format('Ymd').'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
