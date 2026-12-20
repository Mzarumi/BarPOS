<div class="space-y-4 sm:space-y-5"
     x-data="powerBiCharts(@js([
        'currency' => $company->currency_code,
        'canViewMargins' => $canViewMargins,
        'trend' => $data['trend'],
        'byCategory' => $data['by_category'],
        'byPayment' => $data['by_payment'],
        'heatmap' => $data['hourly_heatmap'],
        'waterfall' => $data['pnl_waterfall'],
        'topProducts' => $data['top_products'],
     ]))"
     x-init="initCharts()"
     @analytics-updated.window="updateCharts($event.detail.payload)">

    <!-- Header + Inline Quick Q&A Bar -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Analytics BI Studio</h1>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-100 text-emerald-800">Live</span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500">{{ $company->name }} · {{ $data['period']['label'] }} · Tap any chart slice to cross-filter</p>
        </div>

        @perm('reporting.qa.ask')
        <form wire:submit="askQuick" class="flex items-center gap-2 w-full lg:w-96">
            <div class="relative flex-1">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input wire:model="quickQuestion" type="text" placeholder="Ask: Top 5 beers this month..."
                       class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-300 bg-white text-xs sm:text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 outline-none">
            </div>
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-700 text-white text-xs font-bold shrink-0">Ask</button>
        </form>
        @endperm
    </div>

    <!-- Sticky Slicer Bar -->
    <div class="sticky top-16 z-20 -mx-4 px-4 lg:mx-0 lg:px-0 py-2 bg-slate-50/95 backdrop-blur border-b border-slate-200/70 lg:border-0">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                @foreach(['7d' => '7D', '30d' => '30D', '90d' => '90D', 'ytd' => 'YTD'] as $key => $lbl)
                    <button wire:click="setRange('{{ $key }}')"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition shrink-0 {{ $range === $key ? 'bg-slate-900 text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100' }}">
                        {{ $lbl }}
                    </button>
                @endforeach

                <select wire:change="toggleCategory($event.target.value ? parseInt($event.target.value) : null)"
                        class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700">
                    <option value="">All Categories</option>
                    @foreach($categories as $c)
                        <option value="{{ $c->id }}" @selected($categoryId === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>

                <select wire:change="togglePayment($event.target.value || null)"
                        class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700">
                    <option value="">All Payments</option>
                    <option value="mpesa" @selected($paymentMethod === 'mpesa')>M-Pesa</option>
                    <option value="cash" @selected($paymentMethod === 'cash')>Cash</option>
                    <option value="card" @selected($paymentMethod === 'card')>Card / PDQ</option>
                    <option value="credit_tab" @selected($paymentMethod === 'credit_tab')>Credit Tab</option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                <div wire:loading.flex wire:target="setRange,toggleCategory,togglePayment,clearFilters"
                     class="items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[11px] font-semibold text-emerald-700">
                    <svg class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                    </svg>
                    <span>Updating charts...</span>
                </div>

                @if($activeCategoryName || $paymentMethod)
                    <div class="flex items-center gap-1.5 text-[11px]">
                        @if($activeCategoryName)
                            <button wire:click="toggleCategory(null)" class="px-2 py-1 rounded-full bg-emerald-100 text-emerald-800 font-bold">
                                {{ $activeCategoryName }} ✕
                            </button>
                        @endif
                        @if($paymentMethod)
                            <button wire:click="togglePayment(null)" class="px-2 py-1 rounded-full bg-sky-100 text-sky-800 font-bold uppercase">
                                {{ $paymentMethod }} ✕
                            </button>
                        @endif
                        <button wire:click="clearFilters" class="text-slate-500 hover:text-slate-800 font-semibold underline ml-1">Reset</button>
                    </div>
                @endif

                @perm('reporting.export')
                <a href="{{ $exportUrl }}" class="hidden sm:inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    Export CSV
                </a>
                @endperm
            </div>
        </div>
    </div>

    <!-- Mobile-First Swipeable KPI Strip -->
    @php $k = $data['kpis']; @endphp
    <div class="flex overflow-x-auto snap-x snap-mandatory gap-3 pb-1 -mx-4 px-4 sm:mx-0 sm:px-0 sm:grid sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <!-- Revenue -->
        <div class="min-w-[200px] snap-start bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Revenue</div>
            <div class="mt-1.5 text-lg font-extrabold font-mono text-slate-900">{{ number_format($k['revenue']['value'], 0) }}</div>
            <div class="mt-1 flex items-center gap-1.5 text-[11px]">
                <span class="text-slate-400 font-mono">{{ $company->currency_code }}</span>
                @if($k['revenue']['delta_pct'] !== null)
                    <span class="font-bold {{ $k['revenue']['delta_pct'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                        {{ $k['revenue']['delta_pct'] >= 0 ? '▲' : '▼' }} {{ abs($k['revenue']['delta_pct']) }}%
                    </span>
                @endif
            </div>
        </div>

        <!-- Gross Profit -->
        <div class="min-w-[200px] snap-start bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Gross Profit</div>
            @if($k['gross_profit'])
                <div class="mt-1.5 text-lg font-extrabold font-mono text-emerald-700">{{ number_format($k['gross_profit']['value'], 0) }}</div>
                <div class="mt-1 text-[11px] font-bold text-emerald-600">{{ $k['gross_profit']['margin_pct'] }}% margin</div>
            @else
                <div class="mt-2 text-xs text-slate-400 italic">Restricted</div>
            @endif
        </div>

        <!-- Receipts -->
        <div class="min-w-[180px] snap-start bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Receipts</div>
            <div class="mt-1.5 text-lg font-extrabold font-mono text-slate-900">{{ number_format($k['receipts']['value']) }}</div>
            <div class="mt-1 text-[11px] text-slate-500 font-mono">Avg {{ number_format($k['receipts']['avg_ticket'], 0) }}</div>
        </div>

        <!-- M-Pesa Share -->
        <div class="min-w-[180px] snap-start bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">M-Pesa Share</div>
            <div class="mt-1.5 text-lg font-extrabold font-mono text-emerald-600">{{ $k['mpesa_share_pct']['value'] }}%</div>
            <div class="mt-1 text-[11px] text-slate-500 font-mono">{{ number_format($k['mpesa_share_pct']['mpesa_total'], 0) }}</div>
        </div>

        <!-- Cash Variance -->
        <div class="min-w-[180px] snap-start bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Cash Variance</div>
            <div class="mt-1.5 text-lg font-extrabold font-mono {{ $k['cash_variance']['value'] < 0 ? 'text-rose-600' : 'text-slate-900' }}">
                {{ number_format($k['cash_variance']['value'], 0) }}
            </div>
            <div class="mt-1 text-[11px] text-slate-500">{{ $k['cash_variance']['flagged_count'] }} flagged / {{ $k['cash_variance']['shifts_count'] }} shifts</div>
        </div>

        <!-- Inventory Valuation -->
        <div class="min-w-[200px] snap-start bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Stock Valuation</div>
            <div class="mt-1.5 text-lg font-extrabold font-mono text-slate-900">{{ number_format($k['inventory_valuation']['value'], 0) }}</div>
            <div class="mt-1 text-[11px] font-semibold {{ $k['inventory_valuation']['low_stock_count'] > 0 ? 'text-amber-600' : 'text-emerald-600' }}">
                {{ $k['inventory_valuation']['low_stock_count'] }} item(s) low/watch
            </div>
        </div>
    </div>

    <!-- Primary Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <h2 class="text-sm font-bold text-slate-900">Revenue @if($canViewMargins)&amp; Gross Profit @endif Trend</h2>
                <span class="text-[10px] uppercase font-semibold text-slate-400">{{ $company->currency_code }}</span>
            </div>
            <div wire:ignore x-ref="trendChart" class="min-h-[240px]"></div>
        </div>

        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <h2 class="text-sm font-bold text-slate-900">Payment Mix</h2>
                <span class="text-[10px] font-semibold text-emerald-700">Tap slice to filter</span>
            </div>
            <div wire:ignore x-ref="paymentChart" class="min-h-[240px]"></div>
        </div>
    </div>

    <!-- Cross-Filter Category + Hourly Rush Heatmap -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <h2 class="text-sm font-bold text-slate-900">Sales by Category</h2>
                <span class="text-[10px] font-semibold text-emerald-700">Tap slice to cross-filter</span>
            </div>
            <div wire:ignore x-ref="categoryChart" class="min-h-[260px]"></div>
        </div>

        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
            <div class="flex items-center justify-between mb-2">
                <h2 class="text-sm font-bold text-slate-900">Hourly Rush Heatmap (Day × Hour)</h2>
                <span class="text-[10px] uppercase font-semibold text-slate-400">16:00 – 23:00</span>
            </div>
            <div wire:ignore x-ref="heatmapChart" class="min-h-[260px]"></div>
        </div>
    </div>

    <!-- P&L Waterfall + Top Products -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        @if($canViewMargins)
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900 mb-2">Live P&amp;L Breakdown (G/L)</h2>
            <div wire:ignore x-ref="waterfallChart" class="min-h-[250px]"></div>
        </div>
        @endif

        <div class="{{ $canViewMargins ? 'lg:col-span-7' : 'lg:col-span-12' }} bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900 mb-2">Top Selling Drinks</h2>
            <div wire:ignore x-ref="topProductsChart" class="min-h-[250px]"></div>
        </div>
    </div>

    <!-- Stock Runway & Cashier Leaderboard -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Stock Runway (Days Until Stockout)</h2>
                <a href="{{ route('inventory.ledger') }}" class="text-xs font-semibold text-emerald-700 hover:underline">Ledger →</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 text-left">Item</th>
                            <th class="px-4 py-2 text-right">On Hand</th>
                            <th class="px-4 py-2 text-right">Days Left</th>
                            <th class="px-4 py-2 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach(array_slice($data['stock_runway'], 0, 8) as $sr)
                            <tr>
                                <td class="px-4 py-2 font-medium text-slate-800">{{ $sr['name'] }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ number_format($sr['on_hand'], 1) }}</td>
                                <td class="px-4 py-2 text-right font-mono font-bold">{{ $sr['days_left'] >= 999 ? '∞' : number_format($sr['days_left'], 1).'d' }}</td>
                                <td class="px-4 py-2 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $sr['status'] === 'critical' ? 'bg-rose-100 text-rose-700' : ($sr['status'] === 'watch' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700') }}">
                                        {{ $sr['status'] }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Cashier &amp; Variance Leaderboard</h2>
                <a href="{{ route('pos.shifts') }}" class="text-xs font-semibold text-emerald-700 hover:underline">Shifts →</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 text-left">Cashier</th>
                            <th class="px-4 py-2 text-right">Receipts</th>
                            <th class="px-4 py-2 text-right">Revenue</th>
                            <th class="px-4 py-2 text-right">Variance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($data['cashier_leaderboard'] as $cl)
                            <tr>
                                <td class="px-4 py-2 font-medium text-slate-800">{{ $cl['name'] }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ $cl['receipts'] }}</td>
                                <td class="px-4 py-2 text-right font-mono font-bold">{{ number_format($cl['revenue'], 0) }}</td>
                                <td class="px-4 py-2 text-right font-mono font-bold {{ $cl['cash_variance'] < 0 ? 'text-rose-600' : ($cl['cash_variance'] > 0 ? 'text-amber-600' : 'text-emerald-700') }}">
                                    {{ number_format($cl['cash_variance'], 0) }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No cashier activity in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Drill-Through Matching Receipts -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-sm font-bold text-slate-900">Drill-Through Receipts ({{ count($data['drill_receipts']) }})</h2>
            <a href="{{ route('pos.sales') }}" class="text-xs font-semibold text-emerald-700 hover:underline">All Sales →</a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Receipt</th>
                        <th class="px-4 py-2 text-left">Time</th>
                        <th class="px-4 py-2 text-left">Cashier</th>
                        <th class="px-4 py-2 text-left">Tenders</th>
                        <th class="px-4 py-2 text-right">Amount</th>
                        <th class="px-4 py-2 text-right">Print</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($data['drill_receipts'] as $r)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2 font-mono font-bold text-slate-900">{{ $r['receipt_no'] }}</td>
                            <td class="px-4 py-2 text-slate-500">{{ $r['completed_at'] }}</td>
                            <td class="px-4 py-2">{{ $r['cashier'] }}</td>
                            <td class="px-4 py-2 font-mono text-[10px] text-slate-600">{{ $r['payments'] }}</td>
                            <td class="px-4 py-2 text-right font-mono font-bold">{{ $company->currency_code }} {{ number_format($r['total_amount'], 0) }}</td>
                            <td class="px-4 py-2 text-right">
                                <a href="{{ route('pos.receipt', $r['id']) }}" target="_blank" class="text-emerald-700 font-semibold hover:underline">80mm</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">No receipts match the current filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    function powerBiCharts(initial) {
        return {
            payload: initial,
            charts: {},
            initCharts() {
                this.$nextTick(() => this.renderAll());
            },
            updateCharts(newPayload) {
                this.payload = newPayload;
                this.$nextTick(() => this.renderAll());
            },
            destroy(key) {
                if (this.charts[key]) {
                    try { this.charts[key].destroy(); } catch (e) {}
                    delete this.charts[key];
                }
                const refMap = {
                    trend: 'trendChart',
                    payment: 'paymentChart',
                    category: 'categoryChart',
                    heatmap: 'heatmapChart',
                    waterfall: 'waterfallChart',
                    topProducts: 'topProductsChart',
                };
                const ref = refMap[key] ? this.$refs[refMap[key]] : null;
                if (ref) {
                    ref.innerHTML = '';
                }
            },
            renderAll() {
                if (!window.ApexCharts) return;
                const p = this.payload;
                const fmt = (v) => p.currency + ' ' + Number(v || 0).toLocaleString();

                // 1. Trend Area Chart
                this.destroy('trend');
                if (this.$refs.trendChart) {
                    const series = [{ name: 'Revenue', data: p.trend.revenue || [] }];
                    if (p.canViewMargins) {
                        series.push({ name: 'Gross Profit', data: p.trend.gross_profit || [] });
                    }
                    this.charts.trend = new ApexCharts(this.$refs.trendChart, {
                        chart: { type: 'area', height: 245, toolbar: { show: false }, fontFamily: 'inherit' },
                        colors: ['#059669', '#0ea5e9'],
                        stroke: { curve: 'smooth', width: 2.5 },
                        fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.03 } },
                        dataLabels: { enabled: false },
                        xaxis: { categories: p.trend.labels || [], labels: { rotate: -30, style: { fontSize: '10px' } } },
                        yaxis: { labels: { formatter: (v) => Number(v).toLocaleString() } },
                        tooltip: { y: { formatter: fmt } },
                        series,
                    });
                    this.charts.trend.render();
                }

                // 2. Payment Mix Donut (Interactive cross-filter!)
                this.destroy('payment');
                if (this.$refs.paymentChart) {
                    const items = p.byPayment || [];
                    this.charts.payment = new ApexCharts(this.$refs.paymentChart, {
                        chart: {
                            type: 'donut',
                            height: 245,
                            fontFamily: 'inherit',
                            events: {
                                dataPointSelection: (e, ctx, cfg) => {
                                    const clicked = items[cfg.dataPointIndex];
                                    if (clicked) this.$wire.togglePayment(clicked.method);
                                },
                            },
                        },
                        labels: items.map(i => i.label),
                        series: items.map(i => i.amount),
                        colors: ['#059669', '#0f172a', '#0284c7', '#f59e0b'],
                        legend: { position: 'bottom', fontSize: '11px' },
                        tooltip: { y: { formatter: fmt } },
                        noData: { text: 'No payment data' },
                    });
                    this.charts.payment.render();
                }

                // 3. Category Donut (Interactive cross-filter!)
                this.destroy('category');
                if (this.$refs.categoryChart) {
                    const cats = p.byCategory || [];
                    this.charts.category = new ApexCharts(this.$refs.categoryChart, {
                        chart: {
                            type: 'donut',
                            height: 265,
                            fontFamily: 'inherit',
                            events: {
                                dataPointSelection: (e, ctx, cfg) => {
                                    const clicked = cats[cfg.dataPointIndex];
                                    if (clicked && clicked.category_id) this.$wire.toggleCategory(clicked.category_id);
                                },
                            },
                        },
                        labels: cats.map(c => c.name),
                        series: cats.map(c => c.revenue),
                        colors: ['#059669', '#7c3aed', '#e11d48', '#0284c7', '#f59e0b'],
                        legend: { position: 'bottom', fontSize: '11px' },
                        tooltip: { y: { formatter: fmt } },
                        noData: { text: 'No category sales' },
                    });
                    this.charts.category.render();
                }

                // 4. Hourly Rush Heatmap
                this.destroy('heatmap');
                if (this.$refs.heatmapChart) {
                    this.charts.heatmap = new ApexCharts(this.$refs.heatmapChart, {
                        chart: { type: 'heatmap', height: 265, toolbar: { show: false }, fontFamily: 'inherit' },
                        dataLabels: { enabled: false },
                        colors: ['#059669'],
                        plotOptions: {
                            heatmap: {
                                radius: 4,
                                colorScale: {
                                    ranges: [
                                        { from: 0, to: 0, color: '#f1f5f9', name: 'Quiet' },
                                        { from: 1, to: 10000, color: '#a7f3d0', name: 'Steady' },
                                        { from: 10001, to: 25000, color: '#10b981', name: 'Busy' },
                                        { from: 25001, to: 9999999, color: '#065f46', name: 'Peak Rush' },
                                    ],
                                },
                            },
                        },
                        tooltip: { y: { formatter: fmt } },
                        series: p.heatmap || [],
                    });
                    this.charts.heatmap.render();
                }

                // 5. P&L Breakdown Bar
                this.destroy('waterfall');
                if (p.canViewMargins && this.$refs.waterfallChart) {
                    const wf = p.waterfall || [];
                    this.charts.waterfall = new ApexCharts(this.$refs.waterfallChart, {
                        chart: { type: 'bar', height: 250, toolbar: { show: false }, fontFamily: 'inherit' },
                        plotOptions: { bar: { distributed: true, borderRadius: 6, columnWidth: '58%' } },
                        colors: wf.map(w => w.type === 'negative' ? '#e11d48' : (w.type === 'total' ? '#0f172a' : (w.type === 'subtotal' ? '#0284c7' : '#059669'))),
                        dataLabels: { enabled: false },
                        legend: { show: false },
                        xaxis: { categories: wf.map(w => w.label), labels: { style: { fontSize: '10px' } } },
                        yaxis: { labels: { formatter: (v) => Number(v).toLocaleString() } },
                        tooltip: { y: { formatter: fmt } },
                        series: [{ name: 'Amount', data: wf.map(w => w.value) }],
                    });
                    this.charts.waterfall.render();
                }

                // 6. Top Products Horizontal Bar
                this.destroy('topProducts');
                if (this.$refs.topProductsChart) {
                    const tp = p.topProducts || [];
                    this.charts.topProducts = new ApexCharts(this.$refs.topProductsChart, {
                        chart: { type: 'bar', height: 250, toolbar: { show: false }, fontFamily: 'inherit' },
                        plotOptions: { bar: { horizontal: true, borderRadius: 5, barHeight: '65%' } },
                        colors: ['#0f172a'],
                        dataLabels: { enabled: false },
                        xaxis: { categories: tp.map(i => i.name.slice(0, 26)), labels: { formatter: (v) => Number(v).toLocaleString() } },
                        tooltip: { y: { formatter: fmt } },
                        series: [{ name: 'Revenue', data: tp.map(i => i.revenue) }],
                        noData: { text: 'No product sales in period' },
                    });
                    this.charts.topProducts.render();
                }
            },
        };
    }
</script>
