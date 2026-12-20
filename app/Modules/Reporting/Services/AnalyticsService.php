<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemLedgerEntry;
use App\Modules\Inventory\Models\ValueEntry;
use App\Modules\Pos\Models\PosPayment;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\PosSaleLine;
use App\Modules\Pos\Models\PosShift;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    public function __construct(private readonly FinancialReportService $financialReports)
    {
    }

    /**
     * Resolve timeframe range + equal-length prior period for KPI delta calculations.
     *
     * @param  array<string, mixed>  $filters
     * @return array{from: Carbon, to: Carbon, prev_from: Carbon, prev_to: Carbon, label: string, days: int}
     */
    public function resolvePeriod(array $filters): array
    {
        $today = Carbon::today();
        $range = (string) ($filters['range'] ?? '30d');

        if ($range === 'custom' && ! empty($filters['from']) && ! empty($filters['to'])) {
            $from = Carbon::parse($filters['from'])->startOfDay();
            $to = Carbon::parse($filters['to'])->endOfDay();
            $days = max(1, (int) $from->diffInDays($to->copy()->startOfDay()) + 1);
            $label = $from->format('M j').' – '.$to->format('M j, Y');
        } elseif ($range === '7d') {
            $from = $today->copy()->subDays(6)->startOfDay();
            $to = $today->copy()->endOfDay();
            $days = 7;
            $label = 'Last 7 Days';
        } elseif ($range === '90d') {
            $from = $today->copy()->subDays(89)->startOfDay();
            $to = $today->copy()->endOfDay();
            $days = 90;
            $label = 'Last 90 Days';
        } elseif ($range === 'ytd') {
            $from = $today->copy()->startOfYear();
            $to = $today->copy()->endOfDay();
            $days = max(1, (int) $from->diffInDays($today) + 1);
            $label = 'Year to Date';
        } else {
            $from = $today->copy()->subDays(29)->startOfDay();
            $to = $today->copy()->endOfDay();
            $days = 30;
            $label = 'Last 30 Days';
        }

        $prevTo = $from->copy()->subSecond();
        $prevFrom = $from->copy()->subDays($days)->startOfDay();

        return [
            'from' => $from,
            'to' => $to,
            'prev_from' => $prevFrom,
            'prev_to' => $prevTo,
            'label' => $label,
            'days' => $days,
        ];
    }

    /**
     * Complete Power BI-grade dataset supporting live cross-filtering across every chart.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function dashboard(Company $company, array $filters = [], bool $canViewMargins = true): array
    {
        $period = $this->resolvePeriod($filters);
        $categoryId = ! empty($filters['category_id']) ? (int) $filters['category_id'] : null;
        $paymentMethod = ! empty($filters['payment_method']) ? (string) $filters['payment_method'] : null;
        $locationId = ! empty($filters['location_id']) ? (int) $filters['location_id'] : null;
        $cashierId = ! empty($filters['cashier_id']) ? (int) $filters['cashier_id'] : null;

        // Fetch completed sales for current & prior period
        $currentSales = $this->fetchSales($company, $period['from'], $period['to'], $locationId, $cashierId, $paymentMethod);
        $prevSales = $this->fetchSales($company, $period['prev_from'], $period['prev_to'], $locationId, $cashierId, $paymentMethod);

        // If cross-filtered by category, scope sales to those containing lines in that category
        $currentLines = $this->linesForSales($currentSales, $categoryId);
        $prevLines = $this->linesForSales($prevSales, $categoryId);

        if ($categoryId !== null) {
            $matchingIds = $currentLines->pluck('pos_sale_id')->unique()->all();
            $currentSales = $currentSales->whereIn('id', $matchingIds)->values();
            $prevMatchingIds = $prevLines->pluck('pos_sale_id')->unique()->all();
            $prevSales = $prevSales->whereIn('id', $prevMatchingIds)->values();
        }

        // Core KPIs (using line_total when category-filtered, else sale total_amount)
        $revCurrent = (float) ($categoryId !== null ? $currentLines->sum('line_total') : $currentSales->sum('total_amount'));
        $revPrev = (float) ($categoryId !== null ? $prevLines->sum('line_total') : $prevSales->sum('total_amount'));
        $cogsCurrent = (float) $currentLines->sum('total_cost');
        $cogsPrev = (float) $prevLines->sum('total_cost');
        $gpCurrent = round($revCurrent - $cogsCurrent, 2);
        $gpPrev = round($revPrev - $cogsPrev, 2);
        $receiptsCurrent = $currentSales->count();
        $receiptsPrev = $prevSales->count();
        $avgTicket = $receiptsCurrent > 0 ? round($revCurrent / $receiptsCurrent, 2) : 0.0;
        $marginPct = $revCurrent > 0 ? round(($gpCurrent / $revCurrent) * 100, 1) : 0.0;

        // Daily trend buckets (PHP-side for 100% MySQL + SQLite parity)
        $trend = $this->buildDailyTrend($currentSales, $currentLines, $period['from'], $period['to'], $categoryId !== null, $canViewMargins);

        // Category breakdown (intentionally NOT filtered by category_id so user can click another slice!)
        $unfilteredCurrentSales = $categoryId !== null
            ? $this->fetchSales($company, $period['from'], $period['to'], $locationId, $cashierId, $paymentMethod)
            : $currentSales;
        $byCategory = $this->buildCategoryBreakdown($unfilteredCurrentSales, $canViewMargins);

        // Payment mix (intentionally NOT filtered by payment_method so user can switch slices!)
        $paymentScopeSales = $paymentMethod !== null
            ? $this->fetchSales($company, $period['from'], $period['to'], $locationId, $cashierId, null)
            : $currentSales;
        if ($categoryId !== null && $paymentMethod !== null) {
            $pLines = $this->linesForSales($paymentScopeSales, $categoryId);
            $paymentScopeSales = $paymentScopeSales->whereIn('id', $pLines->pluck('pos_sale_id')->unique()->all())->values();
        }
        $byPayment = $this->buildPaymentMix($paymentScopeSales);

        $mpesaTotal = (float) (collect($byPayment)->firstWhere('method', 'mpesa')['amount'] ?? 0);
        $cashTotal = (float) (collect($byPayment)->firstWhere('method', 'cash')['amount'] ?? 0);
        $payGrand = (float) collect($byPayment)->sum('amount');
        $mpesaShare = $payGrand > 0 ? round(($mpesaTotal / $payGrand) * 100, 1) : 0.0;

        // Shift cash variance summary
        $shifts = PosShift::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereIn('status', ['closed', 'approved'])
            ->whereBetween('opened_at', [$period['from'], $period['to']])
            ->get();
        $totalVariance = round((float) $shifts->sum('cash_variance'), 2);
        $flaggedShifts = $shifts->filter(fn (PosShift $s) => abs((float) $s->cash_variance) > 0.009)->count();

        // Inventory valuation & Stock Runway
        $inventoryVal = round((float) ValueEntry::withoutGlobalScopes()->where('company_id', $company->id)->sum('cost_amount_actual'), 2);
        $stockRunway = $this->buildStockRunway($company, 30);
        $lowStockCount = collect($stockRunway)->whereIn('status', ['critical', 'watch'])->count();

        // Hourly Rush Heatmap (Day × Hour)
        $hourlyHeatmap = $this->buildHourlyHeatmap($currentSales);

        // Live P&L Waterfall (from immutable G/L Entries!)
        $pnl = $this->financialReports->incomeStatement($company, $period['from'], $period['to']);
        $pnlWaterfall = $canViewMargins ? [
            ['label' => 'Gross Revenue', 'value' => round((float) $pnl['total_income'], 2), 'type' => 'positive'],
            ['label' => 'COGS', 'value' => -round((float) $pnl['total_cogs'], 2), 'type' => 'negative'],
            ['label' => 'Gross Profit', 'value' => round((float) $pnl['gross_profit'], 2), 'type' => 'subtotal'],
            ['label' => 'Expenses', 'value' => -round((float) $pnl['total_expenses'], 2), 'type' => 'negative'],
            ['label' => 'Net Income', 'value' => round((float) $pnl['net_income'], 2), 'type' => 'total'],
        ] : [];

        // Top Products & Cashier Leaderboard
        $topProducts = $this->buildTopProducts($currentLines, 8, $canViewMargins);
        $cashierLeaderboard = $this->buildCashierLeaderboard($currentSales, $shifts);

        // Drill-through receipts
        $drillReceipts = $currentSales
            ->sortByDesc(fn (PosSale $s) => $s->completed_at?->timestamp ?? 0)
            ->take(25)
            ->map(fn (PosSale $s): array => [
                'id' => $s->id,
                'receipt_no' => $s->receipt_no,
                'completed_at' => ($s->completed_at ?? $s->created_at)->format('M j, H:i'),
                'cashier' => $s->cashier?->name ?? 'Unknown',
                'total_amount' => round((float) $s->total_amount, 2),
                'payments' => $s->payments->where('status', 'posted')->map(fn (PosPayment $p) => strtoupper($p->payment_method))->unique()->implode(' + '),
            ])
            ->values()
            ->all();

        return [
            'period' => [
                'from' => $period['from']->toDateString(),
                'to' => $period['to']->toDateString(),
                'label' => $period['label'],
                'days' => $period['days'],
            ],
            'kpis' => [
                'revenue' => [
                    'value' => round($revCurrent, 2),
                    'prev' => round($revPrev, 2),
                    'delta_pct' => $this->deltaPct($revCurrent, $revPrev),
                    'sparkline' => array_slice($trend['revenue'], -10),
                ],
                'gross_profit' => $canViewMargins ? [
                    'value' => $gpCurrent,
                    'prev' => $gpPrev,
                    'delta_pct' => $this->deltaPct($gpCurrent, $gpPrev),
                    'margin_pct' => $marginPct,
                ] : null,
                'receipts' => [
                    'value' => $receiptsCurrent,
                    'prev' => $receiptsPrev,
                    'delta_pct' => $this->deltaPct((float) $receiptsCurrent, (float) $receiptsPrev),
                    'avg_ticket' => $avgTicket,
                ],
                'mpesa_share_pct' => [
                    'value' => $mpesaShare,
                    'mpesa_total' => round($mpesaTotal, 2),
                    'cash_total' => round($cashTotal, 2),
                ],
                'cash_variance' => [
                    'value' => $totalVariance,
                    'shifts_count' => $shifts->count(),
                    'flagged_count' => $flaggedShifts,
                ],
                'inventory_valuation' => [
                    'value' => $inventoryVal,
                    'low_stock_count' => $lowStockCount,
                ],
            ],
            'trend' => $trend,
            'by_category' => $byCategory,
            'by_payment' => $byPayment,
            'hourly_heatmap' => $hourlyHeatmap,
            'pnl_waterfall' => $pnlWaterfall,
            'top_products' => $topProducts,
            'stock_runway' => $stockRunway,
            'cashier_leaderboard' => $cashierLeaderboard,
            'drill_receipts' => $drillReceipts,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportSalesCsv(Company $company, array $filters = []): string
    {
        $period = $this->resolvePeriod($filters);
        $sales = $this->fetchSales(
            $company,
            $period['from'],
            $period['to'],
            ! empty($filters['location_id']) ? (int) $filters['location_id'] : null,
            ! empty($filters['cashier_id']) ? (int) $filters['cashier_id'] : null,
            ! empty($filters['payment_method']) ? (string) $filters['payment_method'] : null,
        );
        $lines = $this->linesForSales($sales, ! empty($filters['category_id']) ? (int) $filters['category_id'] : null);
        $salesById = $sales->keyBy('id');

        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['Receipt No', 'Date', 'Cashier', 'Item', 'Category', 'Qty', 'UoM', 'Unit Price', 'Discount', 'VAT', 'Line Total', 'FIFO Cost']);

        foreach ($lines as $line) {
            /** @var PosSale|null $sale */
            $sale = $salesById->get($line->pos_sale_id);
            fputcsv($fh, [
                $sale?->receipt_no,
                ($sale?->completed_at ?? $sale?->created_at)?->format('Y-m-d H:i'),
                $sale?->cashier?->name,
                $line->item_name,
                $line->item?->category?->name ?? 'Uncategorized',
                number_format((float) $line->quantity, 2, '.', ''),
                $line->unit_of_measure_code,
                number_format((float) $line->unit_price, 2, '.', ''),
                number_format((float) $line->discount_amount, 2, '.', ''),
                number_format((float) $line->vat_amount, 2, '.', ''),
                number_format((float) $line->line_total, 2, '.', ''),
                number_format((float) $line->total_cost, 2, '.', ''),
            ]);
        }

        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);

        return $csv;
    }

    /**
     * @return Collection<int, PosSale>
     */
    public function fetchSales(
        Company $company,
        CarbonInterface $from,
        CarbonInterface $to,
        ?int $locationId = null,
        ?int $cashierId = null,
        ?string $paymentMethod = null,
    ): Collection {
        return PosSale::withoutGlobalScopes()
            ->with(['cashier', 'payments'])
            ->where('company_id', $company->id)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$from->copy(), $to->copy()])
            ->when($locationId !== null, fn ($q) => $q->where('location_id', $locationId))
            ->when($cashierId !== null, fn ($q) => $q->where('cashier_user_id', $cashierId))
            ->when($paymentMethod !== null, function ($q) use ($paymentMethod): void {
                $q->whereHas('payments', fn ($pq) => $pq->where('payment_method', $paymentMethod)->where('status', 'posted'));
            })
            ->get();
    }

    /**
     * @param  Collection<int, PosSale>  $sales
     * @return Collection<int, PosSaleLine>
     */
    public function linesForSales(Collection $sales, ?int $categoryId = null): Collection
    {
        if ($sales->isEmpty()) {
            return collect();
        }

        return PosSaleLine::withoutGlobalScopes()
            ->with(['item.category'])
            ->whereIn('pos_sale_id', $sales->pluck('id')->all())
            ->where('status', 'active')
            ->when($categoryId !== null, fn ($q) => $q->whereHas('item', fn ($iq) => $iq->where('item_category_id', $categoryId)))
            ->get();
    }

    /**
     * @param  Collection<int, PosSale>  $sales
     * @param  Collection<int, PosSaleLine>  $lines
     * @return array{labels: array<int, string>, revenue: array<int, float>, gross_profit: array<int, float>, receipts: array<int, int>}
     */
    public function buildDailyTrend(
        Collection $sales,
        Collection $lines,
        CarbonInterface $from,
        CarbonInterface $to,
        bool $useLineTotals,
        bool $canViewMargins,
    ): array {
        $saleDates = [];
        foreach ($sales as $s) {
            $saleDates[$s->id] = ($s->completed_at ?? $s->created_at)->toDateString();
        }

        $revByDay = [];
        $cogsByDay = [];
        $cntByDay = [];

        foreach ($sales as $s) {
            $d = $saleDates[$s->id];
            $cntByDay[$d] = ($cntByDay[$d] ?? 0) + 1;
            if (! $useLineTotals) {
                $revByDay[$d] = ($revByDay[$d] ?? 0.0) + (float) $s->total_amount;
            }
        }

        foreach ($lines as $l) {
            $d = $saleDates[$l->pos_sale_id] ?? null;
            if (! $d) {
                continue;
            }
            if ($useLineTotals) {
                $revByDay[$d] = ($revByDay[$d] ?? 0.0) + (float) $l->line_total;
            }
            $cogsByDay[$d] = ($cogsByDay[$d] ?? 0.0) + (float) $l->total_cost;
        }

        $labels = [];
        $revenue = [];
        $grossProfit = [];
        $receipts = [];

        // Keep axis readable on long ranges (show only days with activity if > 35 days)
        $totalDays = (int) $from->diffInDays($to->copy()->startOfDay()) + 1;
        if ($totalDays <= 35) {
            $cursor = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->startOfDay();
            while ($cursor->lte($end)) {
                $key = $cursor->toDateString();
                $r = round($revByDay[$key] ?? 0.0, 2);
                $c = round($cogsByDay[$key] ?? 0.0, 2);
                $labels[] = $cursor->format('M j');
                $revenue[] = $r;
                $grossProfit[] = $canViewMargins ? round($r - $c, 2) : 0.0;
                $receipts[] = $cntByDay[$key] ?? 0;
                $cursor->addDay();
            }
        } else {
            $keys = array_unique(array_merge(array_keys($revByDay), array_keys($cntByDay)));
            sort($keys);
            foreach ($keys as $key) {
                $r = round($revByDay[$key] ?? 0.0, 2);
                $c = round($cogsByDay[$key] ?? 0.0, 2);
                $labels[] = Carbon::parse($key)->format('M j');
                $revenue[] = $r;
                $grossProfit[] = $canViewMargins ? round($r - $c, 2) : 0.0;
                $receipts[] = $cntByDay[$key] ?? 0;
            }
        }

        return [
            'labels' => $labels,
            'revenue' => $revenue,
            'gross_profit' => $grossProfit,
            'receipts' => $receipts,
        ];
    }

    /**
     * @param  Collection<int, PosSale>  $sales
     * @return array<int, array<string, mixed>>
     */
    public function buildCategoryBreakdown(Collection $sales, bool $canViewMargins = true): array
    {
        $lines = $this->linesForSales($sales, null);
        $buckets = [];

        foreach ($lines as $line) {
            $cat = $line->item?->category;
            $key = $cat?->id ?? 0;
            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'category_id' => $cat?->id,
                    'code' => $cat?->code ?? 'OTHER',
                    'name' => $cat?->name ?? 'Other',
                    'revenue' => 0.0,
                    'cogs' => 0.0,
                    'qty' => 0.0,
                ];
            }
            $buckets[$key]['revenue'] += (float) $line->line_total;
            $buckets[$key]['cogs'] += (float) $line->total_cost;
            $buckets[$key]['qty'] += (float) $line->quantity;
        }

        $result = [];
        foreach ($buckets as $b) {
            $rev = round($b['revenue'], 2);
            $cogs = round($b['cogs'], 2);
            $gp = round($rev - $cogs, 2);
            $result[] = [
                'category_id' => $b['category_id'],
                'code' => $b['code'],
                'name' => $b['name'],
                'revenue' => $rev,
                'cogs' => $canViewMargins ? $cogs : null,
                'gross_profit' => $canViewMargins ? $gp : null,
                'margin_pct' => ($canViewMargins && $rev > 0) ? round(($gp / $rev) * 100, 1) : null,
                'qty' => round($b['qty'], 2),
            ];
        }

        usort($result, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return $result;
    }

    /**
     * @param  Collection<int, PosSale>  $sales
     * @return array<int, array<string, mixed>>
     */
    public function buildPaymentMix(Collection $sales): array
    {
        $labels = [
            'mpesa' => 'M-Pesa',
            'cash' => 'Cash',
            'card' => 'Card / PDQ',
            'credit_tab' => 'Credit Tab',
        ];
        $buckets = [];
        $total = 0.0;

        foreach ($sales as $sale) {
            foreach ($sale->payments->where('status', 'posted') as $pay) {
                $m = $pay->payment_method;
                $buckets[$m] ??= ['amount' => 0.0, 'count' => 0];
                $buckets[$m]['amount'] += (float) $pay->amount;
                $buckets[$m]['count'] += 1;
                $total += (float) $pay->amount;
            }
        }

        $out = [];
        foreach ($buckets as $method => $data) {
            $amt = round($data['amount'], 2);
            $out[] = [
                'method' => $method,
                'label' => $labels[$method] ?? strtoupper($method),
                'amount' => $amt,
                'count' => $data['count'],
                'share_pct' => $total > 0 ? round(($amt / $total) * 100, 1) : 0.0,
            ];
        }

        usort($out, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        return $out;
    }

    /**
     * @param  Collection<int, PosSale>  $sales
     * @return array<int, array{name: string, data: array<int, array{x: string, y: float}>}>
     */
    public function buildHourlyHeatmap(Collection $sales): array
    {
        $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $hours = range(16, 23);

        $grid = [];
        foreach ($days as $d) {
            foreach ($hours as $h) {
                $grid[$d][$h] = 0.0;
            }
        }

        foreach ($sales as $sale) {
            $dt = $sale->completed_at ?? $sale->created_at;
            $d = $dt->format('D');
            $h = (int) $dt->format('G');
            if ($h < 16) {
                $h = 16;
            }
            if ($h > 23) {
                $h = 23;
            }
            $grid[$d][$h] = ($grid[$d][$h] ?? 0.0) + (float) $sale->total_amount;
        }

        $series = [];
        foreach (array_reverse($days) as $d) {
            $points = [];
            foreach ($hours as $h) {
                $points[] = [
                    'x' => sprintf('%02d:00', $h),
                    'y' => round($grid[$d][$h] ?? 0.0, 0),
                ];
            }
            $series[] = ['name' => $d, 'data' => $points];
        }

        return $series;
    }

    /**
     * @param  Collection<int, PosSaleLine>  $lines
     * @return array<int, array<string, mixed>>
     */
    public function buildTopProducts(Collection $lines, int $limit = 8, bool $canViewMargins = true): array
    {
        $buckets = [];
        foreach ($lines as $line) {
            $id = $line->item_id;
            if (! isset($buckets[$id])) {
                $buckets[$id] = [
                    'item_id' => $id,
                    'no' => $line->item?->no ?? '',
                    'name' => $line->item_name,
                    'category' => $line->item?->category?->name ?? 'Other',
                    'qty' => 0.0,
                    'revenue' => 0.0,
                    'cogs' => 0.0,
                ];
            }
            $buckets[$id]['qty'] += (float) $line->quantity;
            $buckets[$id]['revenue'] += (float) $line->line_total;
            $buckets[$id]['cogs'] += (float) $line->total_cost;
        }

        $rows = [];
        foreach ($buckets as $b) {
            $rev = round($b['revenue'], 2);
            $cogs = round($b['cogs'], 2);
            $gp = round($rev - $cogs, 2);
            $rows[] = [
                'item_id' => $b['item_id'],
                'no' => $b['no'],
                'name' => $b['name'],
                'category' => $b['category'],
                'qty' => round($b['qty'], 2),
                'revenue' => $rev,
                'cogs' => $canViewMargins ? $cogs : null,
                'gross_profit' => $canViewMargins ? $gp : null,
                'margin_pct' => ($canViewMargins && $rev > 0) ? round(($gp / $rev) * 100, 1) : null,
            ];
        }

        usort($rows, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return array_slice($rows, 0, $limit);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function buildStockRunway(Company $company, int $lookbackDays = 30): array
    {
        $items = Item::withoutGlobalScopes()
            ->with('category')
            ->where('company_id', $company->id)
            ->where('item_type', 'inventory')
            ->where('blocked', false)
            ->get();

        $onHandMap = ItemLedgerEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->groupBy('item_id')
            ->select(['item_id', DB::raw('COALESCE(SUM(quantity), 0) as qty')])
            ->pluck('qty', 'item_id');

        $since = Carbon::today()->subDays($lookbackDays - 1)->toDateString();
        $outMap = ItemLedgerEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('entry_type', 'sale')
            ->whereDate('posting_date', '>=', $since)
            ->groupBy('item_id')
            ->select(['item_id', DB::raw('COALESCE(SUM(ABS(quantity)), 0) as qty_out')])
            ->pluck('qty_out', 'item_id');

        $rows = [];
        foreach ($items as $item) {
            $onHand = round((float) ($onHandMap[$item->id] ?? 0), 2);
            $sold = (float) ($outMap[$item->id] ?? 0);
            $avgDaily = round($sold / max(1, $lookbackDays), 2);
            $daysLeft = $avgDaily > 0 ? round(max(0, $onHand) / $avgDaily, 1) : 999.0;
            $reorder = (float) $item->reorder_point;

            $status = ($onHand <= $reorder || $daysLeft <= 7)
                ? 'critical'
                : ($daysLeft <= 14 ? 'watch' : 'healthy');

            $rows[] = [
                'item_id' => $item->id,
                'no' => $item->no,
                'name' => $item->name,
                'category' => $item->category?->name ?? 'Other',
                'uom' => $item->base_unit_of_measure,
                'on_hand' => $onHand,
                'avg_daily_qty' => $avgDaily,
                'days_left' => $daysLeft,
                'reorder_point' => $reorder,
                'status' => $status,
            ];
        }

        usort($rows, fn ($a, $b) => $a['days_left'] <=> $b['days_left']);

        return $rows;
    }

    /**
     * @param  Collection<int, PosSale>  $sales
     * @param  Collection<int, PosShift>  $shifts
     * @return array<int, array<string, mixed>>
     */
    public function buildCashierLeaderboard(Collection $sales, Collection $shifts): array
    {
        $buckets = [];
        foreach ($sales as $s) {
            $uid = $s->cashier_user_id;
            $buckets[$uid] ??= [
                'user_id' => $uid,
                'name' => $s->cashier?->name ?? 'Unknown',
                'receipts' => 0,
                'revenue' => 0.0,
                'discounts' => 0.0,
                'cash_variance' => 0.0,
            ];
            $buckets[$uid]['receipts'] += 1;
            $buckets[$uid]['revenue'] += (float) $s->total_amount;
            $buckets[$uid]['discounts'] += (float) $s->discount_amount;
        }

        foreach ($shifts as $sh) {
            $uid = $sh->user_id;
            $buckets[$uid] ??= [
                'user_id' => $uid,
                'name' => $sh->user?->name ?? 'Unknown',
                'receipts' => 0,
                'revenue' => 0.0,
                'discounts' => 0.0,
                'cash_variance' => 0.0,
            ];
            $buckets[$uid]['cash_variance'] += (float) $sh->cash_variance;
        }

        $out = [];
        foreach ($buckets as $b) {
            $rev = round($b['revenue'], 2);
            $out[] = [
                'user_id' => $b['user_id'],
                'name' => $b['name'],
                'receipts' => $b['receipts'],
                'revenue' => $rev,
                'avg_ticket' => $b['receipts'] > 0 ? round($rev / $b['receipts'], 2) : 0.0,
                'discounts' => round($b['discounts'], 2),
                'cash_variance' => round($b['cash_variance'], 2),
            ];
        }

        usort($out, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return $out;
    }

    private function deltaPct(float $current, float $previous): ?float
    {
        if (abs($previous) < 0.009) {
            return $current > 0 ? 100.0 : null;
        }

        return round((($current - $previous) / abs($previous)) * 100, 1);
    }
}
