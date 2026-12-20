<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Financial Statements</h1>
            <p class="text-sm text-slate-500">Real-time Trial Balance, Income Statement (P&amp;L), and Balance Sheet generated from immutable G/L Entries.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <label class="text-slate-500">From <input wire:model.live="fromDate" type="date" class="ml-1 rounded border border-slate-300 bg-white px-2 py-1"></label>
            <label class="text-slate-500">To / As Of <input wire:model.live="toDate" type="date" class="ml-1 rounded border border-slate-300 bg-white px-2 py-1"></label>
        </div>
    </div>

    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-2 text-xs font-semibold">
        <button wire:click="$set('tab', 'trial_balance')" class="px-3.5 py-2 rounded-lg {{ $tab === 'trial_balance' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">Trial Balance</button>
        <button wire:click="$set('tab', 'pnl')" class="px-3.5 py-2 rounded-lg {{ $tab === 'pnl' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">Income Statement (P&amp;L)</button>
        <button wire:click="$set('tab', 'bs')" class="px-3.5 py-2 rounded-lg {{ $tab === 'bs' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' }}">Balance Sheet</button>
    </div>

    @if($tab === 'trial_balance')
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-5 py-3 border-b flex items-center justify-between">
                <span class="font-bold text-sm text-slate-900">Trial Balance (As of {{ $toDate }})</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $trialBalance['is_balanced'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                    {{ $trialBalance['is_balanced'] ? 'BALANCED' : 'OUT OF BALANCE' }}
                </span>
            </div>
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Account No.</th>
                        <th class="px-4 py-2.5 text-left">Name</th>
                        <th class="px-4 py-2.5 text-right">Debit ({{ $company->currency_code }})</th>
                        <th class="px-4 py-2.5 text-right">Credit ({{ $company->currency_code }})</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($trialBalance['rows'] as $row)
                        <tr>
                            <td class="px-4 py-2 font-mono">{{ $row['no'] }}</td>
                            <td class="px-4 py-2">{{ $row['name'] }}</td>
                            <td class="px-4 py-2 text-right font-mono">{{ (float)$row['debit'] > 0 ? number_format((float)$row['debit'], 2) : '' }}</td>
                            <td class="px-4 py-2 text-right font-mono">{{ (float)$row['credit'] > 0 ? number_format((float)$row['credit'], 2) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-slate-900 text-white font-bold">
                    <tr>
                        <td colspan="2" class="px-4 py-2.5 text-right">TOTAL</td>
                        <td class="px-4 py-2.5 text-right font-mono">{{ number_format((float)$trialBalance['total_debit'], 2) }}</td>
                        <td class="px-4 py-2.5 text-right font-mono">{{ number_format((float)$trialBalance['total_credit'], 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @elseif($tab === 'pnl')
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-6 space-y-5 text-sm max-w-3xl">
            <h2 class="font-bold text-lg text-slate-900">Income Statement ({{ $fromDate }} to {{ $toDate }})</h2>
            <div>
                <div class="text-xs font-bold uppercase text-slate-400 mb-2">Revenue</div>
                @foreach($pnl['income'] as $r)
                    <div class="flex justify-between py-1 border-b border-slate-100"><span><span class="font-mono text-slate-400 mr-2">{{ $r['no'] }}</span>{{ $r['name'] }}</span><span class="font-mono">{{ number_format((float)$r['amount'], 2) }}</span></div>
                @endforeach
                <div class="flex justify-between py-2 font-bold"><span>Total Revenue</span><span class="font-mono">{{ number_format((float)$pnl['total_income'], 2) }}</span></div>
            </div>
            <div>
                <div class="text-xs font-bold uppercase text-slate-400 mb-2">Cost of Goods Sold</div>
                @foreach($pnl['cogs'] as $r)
                    <div class="flex justify-between py-1 border-b border-slate-100"><span><span class="font-mono text-slate-400 mr-2">{{ $r['no'] }}</span>{{ $r['name'] }}</span><span class="font-mono">{{ number_format((float)$r['amount'], 2) }}</span></div>
                @endforeach
                <div class="flex justify-between py-2 font-bold text-emerald-700 bg-emerald-50 px-3 rounded-lg mt-2"><span>Gross Profit</span><span class="font-mono">{{ number_format((float)$pnl['gross_profit'], 2) }}</span></div>
            </div>
            <div>
                <div class="text-xs font-bold uppercase text-slate-400 mb-2">Operating Expenses</div>
                @foreach($pnl['expenses'] as $r)
                    <div class="flex justify-between py-1 border-b border-slate-100"><span><span class="font-mono text-slate-400 mr-2">{{ $r['no'] }}</span>{{ $r['name'] }}</span><span class="font-mono">{{ number_format((float)$r['amount'], 2) }}</span></div>
                @endforeach
                <div class="flex justify-between py-2 font-bold"><span>Total Expenses</span><span class="font-mono">{{ number_format((float)$pnl['total_expenses'], 2) }}</span></div>
            </div>
            <div class="flex justify-between py-3 px-4 rounded-xl bg-slate-900 text-white font-bold text-base">
                <span>Net Income</span>
                <span class="font-mono">{{ $company->currency_code }} {{ number_format((float)$pnl['net_income'], 2) }}</span>
            </div>
        </div>
    @else
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-6 space-y-5 text-sm max-w-3xl">
            <div class="flex justify-between items-center">
                <h2 class="font-bold text-lg text-slate-900">Balance Sheet (As of {{ $toDate }})</h2>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $balanceSheet['is_balanced'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                    {{ $balanceSheet['is_balanced'] ? 'A = L + E MATCH' : 'MISMATCH' }}
                </span>
            </div>
            <div>
                <div class="text-xs font-bold uppercase text-slate-400 mb-2">Assets</div>
                @foreach($balanceSheet['assets'] as $r)
                    <div class="flex justify-between py-1 border-b border-slate-100"><span><span class="font-mono text-slate-400 mr-2">{{ $r['no'] }}</span>{{ $r['name'] }}</span><span class="font-mono">{{ number_format((float)$r['amount'], 2) }}</span></div>
                @endforeach
                <div class="flex justify-between py-2 font-bold bg-slate-100 px-3 rounded mt-2"><span>TOTAL ASSETS</span><span class="font-mono">{{ number_format((float)$balanceSheet['total_assets'], 2) }}</span></div>
            </div>
            <div>
                <div class="text-xs font-bold uppercase text-slate-400 mb-2">Liabilities</div>
                @foreach($balanceSheet['liabilities'] as $r)
                    <div class="flex justify-between py-1 border-b border-slate-100"><span><span class="font-mono text-slate-400 mr-2">{{ $r['no'] }}</span>{{ $r['name'] }}</span><span class="font-mono">{{ number_format((float)$r['amount'], 2) }}</span></div>
                @endforeach
                <div class="flex justify-between py-2 font-bold"><span>Total Liabilities</span><span class="font-mono">{{ number_format((float)$balanceSheet['total_liabilities'], 2) }}</span></div>
            </div>
            <div>
                <div class="text-xs font-bold uppercase text-slate-400 mb-2">Equity</div>
                @foreach($balanceSheet['equity'] as $r)
                    <div class="flex justify-between py-1 border-b border-slate-100"><span><span class="font-mono text-slate-400 mr-2">{{ $r['no'] }}</span>{{ $r['name'] }}</span><span class="font-mono">{{ number_format((float)$r['amount'], 2) }}</span></div>
                @endforeach
                <div class="flex justify-between py-1 border-b border-slate-100"><span>Current Period Earnings (YTD P&amp;L)</span><span class="font-mono">{{ number_format((float)$balanceSheet['retained_earnings_ytd'], 2) }}</span></div>
                <div class="flex justify-between py-2 font-bold bg-slate-900 text-white px-3 rounded mt-2"><span>TOTAL LIABILITIES &amp; EQUITY</span><span class="font-mono">{{ number_format((float)$balanceSheet['total_liabilities_and_equity'], 2) }}</span></div>
            </div>
        </div>
    @endif
</div>
