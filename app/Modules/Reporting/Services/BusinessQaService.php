<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Services;

use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Company\Models\Company;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Pos\Models\PosShift;
use Carbon\Carbon;

/**
 * 100% local Power BI-style Natural Language Q&A Engine ("Ask Your Business").
 * Zero external API keys or recurring costs; queries live company ledgers & POS tables directly.
 */
class BusinessQaService
{
    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly FinancialReportService $financialReports,
    ) {
    }

    /**
     * @return array{
     *   question: string,
     *   intent: string,
     *   period_label: string,
     *   headline: string,
     *   summary: string,
     *   chart_type: string,
     *   chart_data: array<string, mixed>,
     *   columns: array<int, string>,
     *   rows: array<int, array<int, string>>,
     *   audit_note: string,
     *   follow_ups: array<int, string>
     * }
     */
    public function ask(Company $company, string $question, bool $canViewMargins = true): array
    {
        $raw = trim($question);
        $q = strtolower($raw);
        $currency = $company->currency_code;

        $timeframe = $this->parseTimeframe($q);
        $limit = $this->parseTopLimit($q);
        $matchedCategory = $this->matchCategory($company, $q);

        // 1. Period Comparison Intent
        if (str_contains($q, 'compare') || str_contains($q, ' vs ') || str_contains($q, 'versus')) {
            if (! str_contains($q, 'mpesa') && ! str_contains($q, 'm-pesa') && ! str_contains($q, 'cash')) {
                return $this->answerComparePeriods($company, $raw, $timeframe, $currency, $canViewMargins);
            }
        }

        // 2. Payment Mix (M-Pesa vs Cash vs Card)
        if (str_contains($q, 'mpesa') || str_contains($q, 'm-pesa') || str_contains($q, 'cash') || str_contains($q, 'card') || str_contains($q, 'payment')) {
            if (str_contains($q, 'variance') || str_contains($q, 'short') || str_contains($q, 'over') || str_contains($q, 'cashier')) {
                return $this->answerCashierVariance($company, $raw, $timeframe, $currency);
            }

            return $this->answerPaymentMix($company, $raw, $timeframe, $currency);
        }

        // 3. Cashier & Shift Variance
        if (str_contains($q, 'cashier') || str_contains($q, 'variance') || str_contains($q, 'shortage') || str_contains($q, 'overage') || str_contains($q, 'shift')) {
            return $this->answerCashierVariance($company, $raw, $timeframe, $currency);
        }

        // 4. Low Stock & Runway
        if (str_contains($q, 'low stock') || str_contains($q, 'runway') || str_contains($q, 'run out') || str_contains($q, 'running out') || str_contains($q, 'reorder') || str_contains($q, 'stock')) {
            return $this->answerLowStock($company, $raw);
        }

        // 5. Peak / Busiest Hours
        if (str_contains($q, 'busiest') || str_contains($q, 'peak') || str_contains($q, 'hour') || str_contains($q, 'rush') || str_contains($q, 'time of day')) {
            return $this->answerPeakHours($company, $raw, $timeframe, $currency);
        }

        // 6. Gross Margin & Profit
        if (str_contains($q, 'margin') || str_contains($q, 'profit') || str_contains($q, 'cogs') || str_contains($q, 'profitable')) {
            return $this->answerGrossMargin($company, $raw, $timeframe, $currency, $canViewMargins);
        }

        // 7. Wastage & Operating Expenses
        if (str_contains($q, 'wastage') || str_contains($q, 'breakage') || str_contains($q, 'expense') || str_contains($q, 'rent') || str_contains($q, 'utilit')) {
            return $this->answerWastageAndExpenses($company, $raw, $timeframe, $currency);
        }

        // 8. Top Products (optionally filtered by category)
        if (
            str_contains($q, 'top') || str_contains($q, 'best') || str_contains($q, 'most sold')
            || str_contains($q, 'popular') || str_contains($q, 'selling') || $matchedCategory !== null
        ) {
            return $this->answerTopProducts($company, $raw, $timeframe, $limit, $matchedCategory, $currency, $canViewMargins);
        }

        // 9. General Sales Summary / Trend
        if (str_contains($q, 'sales') || str_contains($q, 'revenue') || str_contains($q, 'how much') || str_contains($q, 'total') || str_contains($q, 'trend')) {
            return $this->answerSalesSummary($company, $raw, $timeframe, $currency, $canViewMargins);
        }

        return [
            'question' => $raw,
            'intent' => 'fallback',
            'period_label' => $timeframe['label'],
            'headline' => 'Try asking about sales, top drinks, M-Pesa vs cash, margins, or low stock.',
            'summary' => 'I analyze your live POS receipts, FIFO Item Ledger, cashier shifts, and immutable G/L entries locally with zero external API fees.',
            'chart_type' => 'none',
            'chart_data' => [],
            'columns' => [],
            'rows' => [],
            'audit_note' => 'Local semantic query engine · '.$company->name,
            'follow_ups' => $this->suggestedQuestions(),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function suggestedQuestions(): array
    {
        return [
            'Top 5 beers this month',
            'M-Pesa vs cash last 30 days',
            'Gross margin by category this month',
            'Which cashier had variance this month?',
            'Low stock items',
            'What are our busiest hours?',
            'Compare sales this week vs last week',
            'Wastage and expenses this month',
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, prev_from: Carbon, prev_to: Carbon, label: string}  $tf
     */
    private function answerComparePeriods(Company $company, string $raw, array $tf, string $currency, bool $canViewMargins): array
    {
        $cur = $this->analytics->fetchSales($company, $tf['from'], $tf['to']);
        $prev = $this->analytics->fetchSales($company, $tf['prev_from'], $tf['prev_to']);

        $curRev = round((float) $cur->sum('total_amount'), 2);
        $prevRev = round((float) $prev->sum('total_amount'), 2);
        $diff = round($curRev - $prevRev, 2);
        $pct = $prevRev > 0 ? round(($diff / $prevRev) * 100, 1) : ($curRev > 0 ? 100.0 : 0.0);

        $dir = $diff >= 0 ? 'up' : 'down';

        return [
            'question' => $raw,
            'intent' => 'compare_periods',
            'period_label' => $tf['label'].' vs Prior Period',
            'headline' => "{$currency} ".number_format($curRev, 2)." ({$dir} ".abs($pct).'% vs prior)',
            'summary' => "Current period generated {$cur->count()} receipts compared to {$prev->count()} in the preceding period ({$tf['prev_from']->format('M j')} – {$tf['prev_to']->format('M j')}).",
            'chart_type' => 'bar',
            'chart_data' => [
                'labels' => ['Prior Period', $tf['label']],
                'series' => [['name' => "Revenue ({$currency})", 'data' => [$prevRev, $curRev]]],
            ],
            'columns' => ['Period', 'Receipts', 'Revenue', 'Avg Ticket'],
            'rows' => [
                ['Prior ('.$tf['prev_from']->format('M j').'–'.$tf['prev_to']->format('M j').')', (string) $prev->count(), $currency.' '.number_format($prevRev, 2), $currency.' '.number_format($prev->count() > 0 ? $prevRev / $prev->count() : 0, 2)],
                [$tf['label'], (string) $cur->count(), $currency.' '.number_format($curRev, 2), $currency.' '.number_format($cur->count() > 0 ? $curRev / $cur->count() : 0, 2)],
            ],
            'audit_note' => 'Source: Completed POS Sales · '.$company->name,
            'follow_ups' => ['M-Pesa vs cash '.$tf['label'], 'Top 5 drinks '.$tf['label'], $canViewMargins ? 'Gross margin by category' : 'What are our busiest hours?'],
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, label: string}  $tf
     */
    private function answerPaymentMix(Company $company, string $raw, array $tf, string $currency): array
    {
        $sales = $this->analytics->fetchSales($company, $tf['from'], $tf['to']);
        $mix = $this->analytics->buildPaymentMix($sales);
        $top = $mix[0] ?? null;

        return [
            'question' => $raw,
            'intent' => 'payment_mix',
            'period_label' => $tf['label'],
            'headline' => $top ? "{$top['label']} leads at {$top['share_pct']}% ({$currency} ".number_format($top['amount'], 2).')' : 'No payments recorded in this period.',
            'summary' => 'Breakdown of posted cash, M-Pesa, card, and credit tab payments across '.$sales->count().' completed receipts.',
            'chart_type' => 'donut',
            'chart_data' => [
                'labels' => array_column($mix, 'label'),
                'series' => array_column($mix, 'amount'),
            ],
            'columns' => ['Payment Method', 'Transactions', 'Total Amount', 'Share %'],
            'rows' => array_map(fn ($m) => [
                $m['label'],
                (string) $m['count'],
                $currency.' '.number_format($m['amount'], 2),
                number_format($m['share_pct'], 1).'%',
            ], $mix),
            'audit_note' => 'Source: Posted POS Payments & Bank Subledger · '.$tf['label'],
            'follow_ups' => ['Compare sales this week vs last week', 'Which cashier had variance this month?', 'Top 5 beers this month'],
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, label: string}  $tf
     */
    private function answerCashierVariance(Company $company, string $raw, array $tf, string $currency): array
    {
        $sales = $this->analytics->fetchSales($company, $tf['from'], $tf['to']);
        $shifts = PosShift::withoutGlobalScopes()
            ->with('user')
            ->where('company_id', $company->id)
            ->whereIn('status', ['closed', 'approved'])
            ->whereBetween('opened_at', [$tf['from'], $tf['to']])
            ->get();

        $board = $this->analytics->buildCashierLeaderboard($sales, $shifts);
        $worst = collect($board)->sortBy(fn ($r) => $r['cash_variance'])->first();

        return [
            'question' => $raw,
            'intent' => 'cashier_variance',
            'period_label' => $tf['label'],
            'headline' => $worst && $worst['cash_variance'] < 0
                ? "{$worst['name']} had a cash shortage of {$currency} ".number_format(abs($worst['cash_variance']), 2)
                : 'No negative cash shortages detected in this period.',
            'summary' => "Analyzed {$shifts->count()} closed/approved shifts across ".count($board).' staff members.',
            'chart_type' => 'bar',
            'chart_data' => [
                'labels' => array_column($board, 'name'),
                'series' => [['name' => "Cash Variance ({$currency})", 'data' => array_column($board, 'cash_variance')]],
            ],
            'columns' => ['Cashier', 'Receipts', 'Sales', 'Cash Variance'],
            'rows' => array_map(fn ($r) => [
                $r['name'],
                (string) $r['receipts'],
                $currency.' '.number_format($r['revenue'], 2),
                $currency.' '.number_format($r['cash_variance'], 2),
            ], $board),
            'audit_note' => 'Source: POS Shifts & G/L 6140 Over/Short · '.$tf['label'],
            'follow_ups' => ['M-Pesa vs cash last 30 days', 'Wastage and expenses this month', 'What are our busiest hours?'],
        ];
    }

    private function answerLowStock(Company $company, string $raw): array
    {
        $runway = array_slice($this->analytics->buildStockRunway($company, 30), 0, 8);
        $critical = collect($runway)->where('status', 'critical')->count();

        return [
            'question' => $raw,
            'intent' => 'low_stock',
            'period_label' => 'Live Stock Snapshot (30d Velocity)',
            'headline' => $critical > 0
                ? "{$critical} item(s) need immediate reorder attention"
                : 'All inventory items have healthy stock runway',
            'summary' => 'Calculated from immutable Item Ledger Entries on-hand vs 30-day average daily sales velocity.',
            'chart_type' => 'bar',
            'chart_data' => [
                'labels' => array_map(fn ($r) => substr($r['name'], 0, 22), $runway),
                'series' => [['name' => 'Est. Days Left', 'data' => array_map(fn ($r) => $r['days_left'] >= 999 ? 60 : $r['days_left'], $runway)]],
            ],
            'columns' => ['Item', 'On Hand', 'Avg/Day', 'Days Left', 'Status'],
            'rows' => array_map(fn ($r) => [
                $r['name'],
                number_format($r['on_hand'], 1).' '.$r['uom'],
                number_format($r['avg_daily_qty'], 2),
                $r['days_left'] >= 999 ? '∞' : number_format($r['days_left'], 1).' d',
                strtoupper($r['status']),
            ], $runway),
            'audit_note' => 'Source: Item Ledger Entries · Real-time',
            'follow_ups' => ['Top 5 beers this month', 'Gross margin by category', 'Wastage and expenses this month'],
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, label: string}  $tf
     */
    private function answerPeakHours(Company $company, string $raw, array $tf, string $currency): array
    {
        $sales = $this->analytics->fetchSales($company, $tf['from'], $tf['to']);
        $byHour = [];
        foreach ($sales as $s) {
            $h = (int) ($s->completed_at ?? $s->created_at)->format('G');
            $byHour[$h] = ($byHour[$h] ?? 0.0) + (float) $s->total_amount;
        }
        ksort($byHour);

        $peakHour = null;
        $peakVal = -1.0;
        foreach ($byHour as $h => $v) {
            if ($v > $peakVal) {
                $peakVal = $v;
                $peakHour = $h;
            }
        }

        $labels = [];
        $vals = [];
        $rows = [];
        foreach ($byHour as $h => $v) {
            $lbl = sprintf('%02d:00', $h);
            $labels[] = $lbl;
            $vals[] = round($v, 2);
            $rows[] = [$lbl.' – '.sprintf('%02d:59', $h), $currency.' '.number_format($v, 2)];
        }

        return [
            'question' => $raw,
            'intent' => 'peak_hours',
            'period_label' => $tf['label'],
            'headline' => $peakHour !== null
                ? 'Peak bar hour is '.sprintf('%02d:00–%02d:59', $peakHour, $peakHour)." ({$currency} ".number_format($peakVal, 2).')'
                : 'No sales timestamps found in this period.',
            'summary' => 'Hourly revenue distribution across '.$sales->count().' completed POS receipts.',
            'chart_type' => 'bar',
            'chart_data' => [
                'labels' => $labels,
                'series' => [['name' => "Revenue ({$currency})", 'data' => $vals]],
            ],
            'columns' => ['Hour Window', 'Total Revenue'],
            'rows' => $rows,
            'audit_note' => 'Source: Completed POS Sales timestamps · '.$tf['label'],
            'follow_ups' => ['Top 5 beers this month', 'Compare sales this week vs last week', 'M-Pesa vs cash last 30 days'],
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, label: string}  $tf
     */
    private function answerGrossMargin(Company $company, string $raw, array $tf, string $currency, bool $canViewMargins): array
    {
        if (! $canViewMargins) {
            return [
                'question' => $raw,
                'intent' => 'gross_margin',
                'period_label' => $tf['label'],
                'headline' => 'Restricted: Profit Margin Access Required',
                'summary' => 'Your role does not hold the [reporting.dashboard.profit_margins] permission to view COGS or profit margins.',
                'chart_type' => 'none',
                'chart_data' => [],
                'columns' => [],
                'rows' => [],
                'audit_note' => 'Protected by Pyramid Permission rule.',
                'follow_ups' => ['Top 5 beers this month', 'M-Pesa vs cash last 30 days', 'Low stock items'],
            ];
        }

        $sales = $this->analytics->fetchSales($company, $tf['from'], $tf['to']);
        $cats = $this->analytics->buildCategoryBreakdown($sales, true);
        $totalRev = (float) collect($cats)->sum('revenue');
        $totalGp = (float) collect($cats)->sum('gross_profit');
        $overallMargin = $totalRev > 0 ? round(($totalGp / $totalRev) * 100, 1) : 0.0;

        return [
            'question' => $raw,
            'intent' => 'gross_margin',
            'period_label' => $tf['label'],
            'headline' => "Overall gross margin is {$overallMargin}% ({$currency} ".number_format($totalGp, 2).' profit)',
            'summary' => 'Computed from POS sales revenue less exact FIFO Cost of Goods Sold per category.',
            'chart_type' => 'bar',
            'chart_data' => [
                'labels' => array_column($cats, 'name'),
                'series' => [
                    ['name' => "Revenue ({$currency})", 'data' => array_column($cats, 'revenue')],
                    ['name' => "Gross Profit ({$currency})", 'data' => array_column($cats, 'gross_profit')],
                ],
            ],
            'columns' => ['Category', 'Revenue', 'FIFO COGS', 'Gross Profit', 'Margin %'],
            'rows' => array_map(fn ($c) => [
                $c['name'],
                $currency.' '.number_format($c['revenue'], 2),
                $currency.' '.number_format((float) $c['cogs'], 2),
                $currency.' '.number_format((float) $c['gross_profit'], 2),
                number_format((float) $c['margin_pct'], 1).'%',
            ], $cats),
            'audit_note' => 'Source: POS Lines + FIFO Value Entries · '.$tf['label'],
            'follow_ups' => ['Wastage and expenses this month', 'Compare sales this week vs last week', 'Top 5 spirits this month'],
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, label: string}  $tf
     */
    private function answerWastageAndExpenses(Company $company, string $raw, array $tf, string $currency): array
    {
        $pnl = $this->financialReports->incomeStatement($company, $tf['from'], $tf['to']);
        $wastage = (float) GlEntry::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereHas('account', fn ($q) => $q->where('no', '5210'))
            ->whereBetween('posting_date', [$tf['from']->toDateString(), $tf['to']->toDateString()])
            ->sum('amount');

        $labels = [];
        $values = [];
        $rows = [];

        if (abs($wastage) > 0.009) {
            $labels[] = 'Breakage / Wastage (5210)';
            $values[] = round($wastage, 2);
            $rows[] = ['5210', 'Inventory Adjustments & Breakage', $currency.' '.number_format($wastage, 2)];
        }

        foreach ($pnl['expenses'] as $exp) {
            $labels[] = $exp['name'];
            $values[] = round((float) $exp['amount'], 2);
            $rows[] = [$exp['no'], $exp['name'], $currency.' '.number_format((float) $exp['amount'], 2)];
        }

        $total = round(array_sum($values), 2);

        return [
            'question' => $raw,
            'intent' => 'wastage_expenses',
            'period_label' => $tf['label'],
            'headline' => "Total wastage & operating expenses: {$currency} ".number_format($total, 2),
            'summary' => 'Pulled straight from immutable G/L Entries (5210 wastage and 6xxx operating expense accounts).',
            'chart_type' => empty($labels) ? 'none' : 'bar',
            'chart_data' => [
                'labels' => $labels,
                'series' => [['name' => "Amount ({$currency})", 'data' => $values]],
            ],
            'columns' => ['G/L No.', 'Account', 'Amount'],
            'rows' => $rows,
            'audit_note' => 'Source: Immutable G/L Entries · '.$tf['label'],
            'follow_ups' => ['Gross margin by category', 'Compare sales this week vs last week', 'Low stock items'],
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, label: string}  $tf
     */
    private function answerTopProducts(
        Company $company,
        string $raw,
        array $tf,
        int $limit,
        ?ItemCategory $category,
        string $currency,
        bool $canViewMargins,
    ): array {
        $sales = $this->analytics->fetchSales($company, $tf['from'], $tf['to']);
        $lines = $this->analytics->linesForSales($sales, $category?->id);
        $top = $this->analytics->buildTopProducts($lines, $limit, $canViewMargins);
        $winner = $top[0] ?? null;
        $catLabel = $category ? $category->name : 'All Products';

        return [
            'question' => $raw,
            'intent' => 'top_items',
            'period_label' => $tf['label'].' · '.$catLabel,
            'headline' => $winner
                ? "{$winner['name']} leads {$catLabel} ({$currency} ".number_format($winner['revenue'], 2).')'
                : "No sales found for {$catLabel} in this period.",
            'summary' => "Top {$limit} selling items ranked by revenue across {$sales->count()} receipts.",
            'chart_type' => empty($top) ? 'none' : 'bar',
            'chart_data' => [
                'labels' => array_map(fn ($r) => substr($r['name'], 0, 24), $top),
                'series' => [['name' => "Revenue ({$currency})", 'data' => array_column($top, 'revenue')]],
            ],
            'columns' => $canViewMargins ? ['Item', 'Qty', 'Revenue', 'Margin %'] : ['Item', 'Qty', 'Revenue'],
            'rows' => array_map(fn ($r) => $canViewMargins
                ? [$r['name'], number_format($r['qty'], 0), $currency.' '.number_format($r['revenue'], 2), number_format((float) $r['margin_pct'], 1).'%']
                : [$r['name'], number_format($r['qty'], 0), $currency.' '.number_format($r['revenue'], 2)], $top),
            'audit_note' => 'Source: Completed POS Sale Lines · '.$tf['label'],
            'follow_ups' => ['M-Pesa vs cash last 30 days', 'Gross margin by category', 'Low stock items'],
        ];
    }

    /**
     * @param  array{from: Carbon, to: Carbon, label: string}  $tf
     */
    private function answerSalesSummary(Company $company, string $raw, array $tf, string $currency, bool $canViewMargins): array
    {
        $dash = $this->analytics->dashboard($company, ['range' => 'custom', 'from' => $tf['from']->toDateString(), 'to' => $tf['to']->toDateString()], $canViewMargins);
        $rev = $dash['kpis']['revenue']['value'];
        $cnt = $dash['kpis']['receipts']['value'];

        $rows = [];
        foreach ($dash['trend']['labels'] as $idx => $lbl) {
            if (($dash['trend']['receipts'][$idx] ?? 0) > 0) {
                $rows[] = [$lbl, (string) $dash['trend']['receipts'][$idx], $currency.' '.number_format($dash['trend']['revenue'][$idx], 2)];
            }
        }

        return [
            'question' => $raw,
            'intent' => 'sales_summary',
            'period_label' => $tf['label'],
            'headline' => "{$currency} ".number_format($rev, 2)." across {$cnt} receipts",
            'summary' => "Average basket size was {$currency} ".number_format($dash['kpis']['receipts']['avg_ticket'], 2).'.',
            'chart_type' => 'area',
            'chart_data' => [
                'labels' => $dash['trend']['labels'],
                'series' => [['name' => "Revenue ({$currency})", 'data' => $dash['trend']['revenue']]],
            ],
            'columns' => ['Date', 'Receipts', 'Revenue'],
            'rows' => array_slice(array_reverse($rows), 0, 12),
            'audit_note' => 'Source: Completed POS Sales · '.$tf['label'],
            'follow_ups' => ['Compare sales this week vs last week', 'Top 5 beers this month', 'M-Pesa vs cash last 30 days'],
        ];
    }

    /**
     * @return array{from: Carbon, to: Carbon, prev_from: Carbon, prev_to: Carbon, label: string}
     */
    private function parseTimeframe(string $q): array
    {
        $today = Carbon::today();

        if (str_contains($q, 'today')) {
            $from = $today->copy()->startOfDay();
            $to = $today->copy()->endOfDay();

            return ['from' => $from, 'to' => $to, 'prev_from' => $from->copy()->subDay(), 'prev_to' => $from->copy()->subSecond(), 'label' => 'Today'];
        }
        if (str_contains($q, 'yesterday')) {
            $from = $today->copy()->subDay()->startOfDay();
            $to = $from->copy()->endOfDay();

            return ['from' => $from, 'to' => $to, 'prev_from' => $from->copy()->subDay(), 'prev_to' => $from->copy()->subSecond(), 'label' => 'Yesterday'];
        }
        if (str_contains($q, 'last week')) {
            $from = $today->copy()->subDays(13)->startOfDay();
            $to = $today->copy()->subDays(7)->endOfDay();

            return ['from' => $from, 'to' => $to, 'prev_from' => $from->copy()->subDays(7), 'prev_to' => $from->copy()->subSecond(), 'label' => 'Last Week'];
        }
        if (str_contains($q, 'this week') || str_contains($q, '7 day') || str_contains($q, '7d') || str_contains($q, 'weekend')) {
            $from = $today->copy()->subDays(6)->startOfDay();
            $to = $today->copy()->endOfDay();

            return ['from' => $from, 'to' => $to, 'prev_from' => $from->copy()->subDays(7), 'prev_to' => $from->copy()->subSecond(), 'label' => 'Last 7 Days'];
        }
        if (str_contains($q, '90 day') || str_contains($q, 'quarter')) {
            $from = $today->copy()->subDays(89)->startOfDay();
            $to = $today->copy()->endOfDay();

            return ['from' => $from, 'to' => $to, 'prev_from' => $from->copy()->subDays(90), 'prev_to' => $from->copy()->subSecond(), 'label' => 'Last 90 Days'];
        }
        if (str_contains($q, 'year') || str_contains($q, 'ytd')) {
            $from = $today->copy()->startOfYear();
            $to = $today->copy()->endOfDay();
            $days = max(1, (int) $from->diffInDays($today) + 1);

            return ['from' => $from, 'to' => $to, 'prev_from' => $from->copy()->subDays($days), 'prev_to' => $from->copy()->subSecond(), 'label' => 'Year to Date'];
        }

        // Default: Last 30 days ("this month" / general queries)
        $from = $today->copy()->subDays(29)->startOfDay();
        $to = $today->copy()->endOfDay();

        return ['from' => $from, 'to' => $to, 'prev_from' => $from->copy()->subDays(30), 'prev_to' => $from->copy()->subSecond(), 'label' => 'Last 30 Days'];
    }

    private function parseTopLimit(string $q): int
    {
        if (preg_match('/top\s+(\d{1,2})/', $q, $matches)) {
            return max(1, min(20, (int) $matches[1]));
        }

        return 5;
    }

    private function matchCategory(Company $company, string $q): ?ItemCategory
    {
        $categories = ItemCategory::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->get();

        foreach ($categories as $cat) {
            $code = strtolower($cat->code);
            $stem = rtrim($code, 's');
            if ($code !== '' && (str_contains($q, $code) || ($stem !== '' && strlen($stem) >= 3 && str_contains($q, $stem)))) {
                return $cat;
            }
        }

        return null;
    }
}
