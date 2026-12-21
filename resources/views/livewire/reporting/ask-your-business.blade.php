<div class="space-y-5 max-w-5xl mx-auto">

    <div>
        <div class="flex items-center gap-2">
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Ask Your Business</h1>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-violet-100 text-violet-800">Local Q&amp;A · Zero API Fees</span>
        </div>
        <p class="text-xs sm:text-sm text-slate-500">Ask plain-English questions about sales, M-Pesa vs cash, top drinks, margins, shifts, or stock runway for <span class="font-semibold">{{ $company->name }}</span>.</p>
    </div>

    <!-- Search Bar -->
    <form wire:submit="ask" class="flex flex-col sm:flex-row gap-2">
        <input wire:model="q" type="text" placeholder="e.g. Top 5 beers this month, or M-Pesa vs cash last 30 days..."
               class="flex-1 rounded-2xl border-2 border-slate-300 bg-white px-4 py-3 text-sm focus:border-emerald-500 outline-none shadow-xs">
        <button type="submit" wire:loading.attr="disabled" wire:target="ask,askSuggested"
                class="px-6 py-3 rounded-2xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-75 text-white font-bold text-sm shadow-xs shrink-0">
            <span wire:loading.remove wire:target="ask,askSuggested">Ask Q&amp;A</span>
            <span wire:loading wire:target="ask,askSuggested">Analyzing...</span>
        </button>
    </form>

    <div wire:loading.flex wire:target="ask,askSuggested"
         class="items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-900 text-emerald-300 text-xs font-semibold">
        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
        <span>Querying live POS, FIFO inventory &amp; G/L ledgers...</span>
    </div>

    <!-- Suggested Prompt Chips -->
    <div class="flex flex-wrap gap-1.5">
        @foreach($suggestions as $prompt)
            <button wire:click="askSuggested('{{ $prompt }}')"
                    class="px-3 py-1.5 rounded-full bg-white border border-slate-200 hover:border-emerald-400 hover:bg-emerald-50 text-xs font-medium text-slate-700 transition">
                {{ $prompt }}
            </button>
        @endforeach
    </div>

    <!-- Live Visual Answer Card -->
    @if($answer)
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="p-5 sm:p-6 bg-slate-900 text-white space-y-1.5">
                <div class="flex flex-wrap items-center gap-2 text-[10px] font-bold uppercase tracking-wider">
                    <span class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300">{{ $answer['period_label'] }}</span>
                    <span class="text-slate-400">{{ $answer['audit_note'] }}</span>
                </div>
                <h2 class="text-lg sm:text-2xl font-extrabold leading-snug">{{ $answer['headline'] }}</h2>
                <p class="text-xs sm:text-sm text-slate-300">{{ $answer['summary'] }}</p>
            </div>

            @if($answer['chart_type'] !== 'none')
                <div class="p-4 sm:p-6 border-b border-slate-100"
                     wire:key="qa-chart-{{ md5(json_encode($answer)) }}"
                     x-data="qaInlineChart(@js([
                         'currency' => $company->currency_code,
                         'chartType' => $answer['chart_type'],
                         'chartData' => $answer['chart_data'],
                     ]))"
                     x-init="$nextTick(() => renderChart())">
                    <div wire:ignore x-ref="qaChart" class="min-h-[260px]"></div>
                </div>
            @endif

            @if(!empty($answer['rows']))
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-slate-500 uppercase">
                            <tr>
                                @foreach($answer['columns'] as $col)
                                    <th class="px-4 py-2.5 text-left">{{ $col }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($answer['rows'] as $row)
                                <tr class="hover:bg-slate-50">
                                    @foreach($row as $cell)
                                        <td class="px-4 py-2 font-mono text-slate-800">{{ $cell }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if(!empty($answer['follow_ups']))
                <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex flex-wrap items-center gap-2">
                    <span class="text-[10px] font-bold uppercase text-slate-400">Follow up:</span>
                    @foreach($answer['follow_ups'] as $fu)
                        <button wire:click="askSuggested('{{ $fu }}')" class="px-2.5 py-1 rounded-full bg-white border border-slate-200 text-xs text-emerald-700 font-semibold hover:bg-emerald-50">
                            {{ $fu }}
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
    @else
        <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-10 text-center space-y-2">
            <div class="text-base font-bold text-slate-800">Tap any question above or type your own</div>
            <p class="text-xs text-slate-500">Every answer is calculated in real time from your company's immutable G/L, Item Ledger, Shifts, and POS Sales.</p>
        </div>
    @endif

    @if(!empty($history))
        <div class="space-y-2">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Recent Questions</div>
            <div class="flex flex-wrap gap-1.5">
                @foreach($history as $h)
                    <button wire:click="askSuggested('{{ addslashes($h) }}')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs text-slate-700">
                        {{ $h }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif
</div>

<script>
    window._qaActiveChart = window._qaActiveChart || null;

    function qaInlineChart(payload) {
        return {
            payload,
            renderChart() {
                if (window._qaActiveChart) {
                    try { window._qaActiveChart.destroy(); } catch (e) {}
                    window._qaActiveChart = null;
                }
                if (!window.ApexCharts || !this.$refs.qaChart || !this.payload || this.payload.chartType === 'none') return;
                this.$refs.qaChart.innerHTML = '';
                const d = this.payload.chartData || {};
                const cur = this.payload.currency || 'KES';

                let opts = {
                    chart: { type: this.payload.chartType, height: 270, toolbar: { show: false }, fontFamily: 'inherit', animations: { enabled: false } },
                    dataLabels: { enabled: false },
                };

                if (this.payload.chartType === 'donut') {
                    opts.labels = d.labels || [];
                    opts.series = d.series || [];
                    opts.colors = ['#059669', '#0f172a', '#0284c7', '#f59e0b'];
                    opts.legend = { position: 'bottom' };
                    opts.tooltip = { y: { formatter: (v) => cur + ' ' + Number(v).toLocaleString() } };
                } else {
                    opts.xaxis = { categories: d.labels || [], labels: { style: { fontSize: '10px' }, rotate: -25 } };
                    opts.series = d.series || [];
                    opts.colors = ['#059669', '#0284c7', '#7c3aed'];
                    if (this.payload.chartType === 'bar') {
                        opts.plotOptions = { bar: { borderRadius: 5, columnWidth: '55%' } };
                    }
                    if (this.payload.chartType === 'area') {
                        opts.stroke = { curve: 'smooth', width: 2.5 };
                        opts.fill = { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.03 } };
                    }
                }

                window._qaActiveChart = new ApexCharts(this.$refs.qaChart, opts);
                window._qaActiveChart.render();
            },
        };
    }
</script>
