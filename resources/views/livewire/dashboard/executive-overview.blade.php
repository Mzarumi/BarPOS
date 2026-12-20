<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Executive Overview</h1>
            <p class="text-sm text-slate-500">
                Live double-entry financial position for <span class="font-semibold text-slate-700">{{ $company->name }}</span>
                ({{ $company->currency_code }})
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold {{ $trialBalance['is_balanced'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                <span class="w-2 h-2 rounded-full {{ $trialBalance['is_balanced'] ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                Trial Balance: {{ $trialBalance['is_balanced'] ? 'Balanced (Dr = Cr)' : 'Out of Balance' }}
            </span>
            @if($company->is_demo)
                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                    CRONUS Demo Company
                </span>
            @endif
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Cash, M-Pesa &amp; Bank</div>
            <div class="mt-2 text-2xl font-bold text-slate-900 font-mono">
                {{ \App\Modules\Core\Support\Money::format($cashAndMpesa, $company->currency_code) }}
            </div>
            <div class="mt-1 text-xs text-slate-500">Tills, M-Pesa &amp; Operating Bank</div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Inventory Valuation</div>
            <div class="mt-2 text-2xl font-bold text-slate-900 font-mono">
                {{ \App\Modules\Core\Support\Money::format($inventoryVal, $company->currency_code) }}
            </div>
            <div class="mt-1 text-xs text-slate-500">{{ $itemCount }} catalogue items (FIFO Value Entries)</div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">YTD Net Revenue</div>
            <div class="mt-2 text-2xl font-bold text-emerald-700 font-mono">
                {{ \App\Modules\Core\Support\Money::format($pnl['total_income'], $company->currency_code) }}
            </div>
            <div class="mt-1 text-xs text-slate-500">Gross Profit: {{ \App\Modules\Core\Support\Money::format($pnl['gross_profit'], $company->currency_code) }}</div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">YTD Net Income</div>
            <div class="mt-2 text-2xl font-bold {{ \App\Modules\Core\Support\Money::lt($pnl['net_income'], '0') ? 'text-rose-600' : 'text-slate-900' }} font-mono">
                {{ \App\Modules\Core\Support\Money::format($pnl['net_income'], $company->currency_code) }}
            </div>
            <div class="mt-1 text-xs text-slate-500">{{ $glCount }} immutable G/L entries</div>
        </div>
    </div>

    <!-- System Readiness & Quick Links -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900 mb-3">Balance Sheet Integrity</h2>
            <div class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <span class="text-slate-500">Total Assets</span>
                    <span class="font-mono font-semibold">{{ \App\Modules\Core\Support\Money::format($balanceSheet['total_assets'], $company->currency_code) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Total Liabilities</span>
                    <span class="font-mono font-semibold">{{ \App\Modules\Core\Support\Money::format($balanceSheet['total_liabilities'], $company->currency_code) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Equity + YTD P&amp;L</span>
                    <span class="font-mono font-semibold">{{ \App\Modules\Core\Support\Money::format(\App\Modules\Core\Support\Money::add($balanceSheet['total_equity'], $balanceSheet['retained_earnings_ytd']), $company->currency_code) }}</span>
                </div>
                <div class="pt-2 border-t border-slate-100 flex justify-between items-center text-xs">
                    <span class="text-slate-500">A = L + E Check</span>
                    <span class="px-2 py-0.5 rounded font-semibold {{ $balanceSheet['is_balanced'] ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                        {{ $balanceSheet['is_balanced'] ? 'EXACT MATCH' : 'MISMATCH' }}
                    </span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900 mb-3">Phase 1 Active Foundation</h2>
            <ul class="space-y-2 text-xs text-slate-600">
                <li class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Multi-Company &amp; CRONUS Copy Engine</li>
                <li class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Pyramid Permissions &amp; Custom Roles</li>
                <li class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Chart of Accounts &amp; Posting Group Matrices</li>
                <li class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Immutable G/L, Item Ledger &amp; Value Entries (FIFO)</li>
                <li class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span> {{ $enabledFeaturesCount }} / {{ $totalFeaturesCount }} Optional Features Enabled</li>
            </ul>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900 mb-3">Quick Actions</h2>
            <div class="grid grid-cols-1 gap-2 text-sm">
                @perm('accounting.coa.view')
                <a href="{{ route('accounting.coa') }}" class="px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50 flex items-center justify-between">
                    <span>Open Chart of Accounts</span><span class="text-slate-400">→</span>
                </a>
                @endperm
                @perm('inventory.items.view')
                <a href="{{ route('inventory.ledger') }}" class="px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50 flex items-center justify-between">
                    <span>Items &amp; FIFO Ledger</span><span class="text-slate-400">→</span>
                </a>
                @endperm
                @perm('company.list')
                <a href="{{ route('companies.index') }}" class="px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50 flex items-center justify-between">
                    <span>Copy Company Engine</span><span class="text-slate-400">→</span>
                </a>
                @endperm
                @perm('security.roles.view')
                <a href="{{ route('security.roles') }}" class="px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50 flex items-center justify-between">
                    <span>Configure Pyramid Permissions</span><span class="text-slate-400">→</span>
                </a>
                @endperm
            </div>
        </div>
    </div>

    <!-- Recent G/L Entries -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-sm font-bold text-slate-900">Recent Immutable G/L Entries</h2>
            @perm('accounting.gl.entries.view')
            <a href="{{ route('accounting.gl-entries') }}" class="text-xs font-semibold text-emerald-700 hover:underline">View All Entries →</a>
            @endperm
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Entry #</th>
                        <th class="px-4 py-2.5 text-left">Date</th>
                        <th class="px-4 py-2.5 text-left">Document No.</th>
                        <th class="px-4 py-2.5 text-left">G/L Account</th>
                        <th class="px-4 py-2.5 text-left">Description</th>
                        <th class="px-4 py-2.5 text-right">Debit</th>
                        <th class="px-4 py-2.5 text-right">Credit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($recentEntries as $entry)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2 font-mono text-slate-500">{{ $entry->entry_no }}</td>
                            <td class="px-4 py-2">{{ $entry->posting_date->format('Y-m-d') }}</td>
                            <td class="px-4 py-2 font-mono font-medium text-slate-800">{{ $entry->document_no }}</td>
                            <td class="px-4 py-2">
                                <span class="font-mono text-slate-500">{{ $entry->account?->no }}</span>
                                {{ $entry->account?->name }}
                            </td>
                            <td class="px-4 py-2 text-slate-600">{{ $entry->description }}</td>
                            <td class="px-4 py-2 text-right font-mono">{{ (float)$entry->debit_amount > 0 ? number_format((float)$entry->debit_amount, 2) : '' }}</td>
                            <td class="px-4 py-2 text-right font-mono">{{ (float)$entry->credit_amount > 0 ? number_format((float)$entry->credit_amount, 2) : '' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-400">No G/L entries posted yet in this company.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
