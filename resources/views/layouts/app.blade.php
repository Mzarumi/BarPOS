<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.pwa-head')
    <title>{{ $title ?? 'BarPOS ERP' }} · {{ app(\App\Modules\Company\Services\CompanyContext::class)->current()?->name ?? 'BarPOS' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="h-full font-sans antialiased text-slate-900" x-data="{ sidebarOpen: false, passwordModalOpen: {{ ($errors->has('current_password') || $errors->has('password')) ? 'true' : 'false' }} }">
<div id="global-progress-bar" aria-hidden="true"></div>
@php
    $activeCompany = app(\App\Modules\Company\Services\CompanyContext::class)->current();
    $user = auth()->user();
    $userCompanies = $user ? $user->companies()->wherePivot('is_active', true)->where('companies.is_active', true)->orderBy('companies.name')->get() : collect();
    $userRoles = ($user && $activeCompany) ? $user->rolesInCompany($activeCompany)->pluck('name')->implode(', ') : '';
    $tierLabel = $activeCompany?->experience_tier === 'simple_pos' ? 'Simple Bar POS' : 'Full ERP';
@endphp

<div class="min-h-full flex">
    <!-- Mobile backdrop -->
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"
         class="fixed inset-0 z-40 bg-slate-900/60 lg:hidden"></div>

    <!-- Sidebar -->
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
           class="fixed inset-y-0 left-0 z-50 w-64 bg-slate-900 text-slate-200 flex flex-col transition-transform duration-200 lg:translate-x-0 lg:static lg:inset-auto">
        <div class="h-16 flex items-center justify-between px-5 border-b border-slate-800">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-emerald-500 text-slate-950 font-bold flex items-center justify-center text-sm shadow">
                    BP
                </div>
                <div>
                    <div class="text-sm font-bold text-white leading-tight">BarPOS ERP</div>
                    <div class="text-[10px] text-emerald-400 uppercase tracking-wider font-semibold">ERP Architecture</div>
                </div>
            </a>
            <button @click="sidebarOpen = false" class="lg:hidden text-slate-400 hover:text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-6 text-sm">
            <div>
                <div class="px-3 mb-2 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Overview &amp; BI</div>
                <div class="space-y-1">
                    <a href="{{ route('dashboard') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('dashboard') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0h6"/></svg>
                        Executive Overview
                    </a>
                    @perm('reporting.dashboard.view')
                    <a href="{{ route('reporting.analytics') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('reporting.analytics') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
                        Analytics BI Studio
                    </a>
                    @endperm
                    @perm('reporting.qa.ask')
                    <a href="{{ route('reporting.qa') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('reporting.qa') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                        Ask Your Business (Q&amp;A)
                    </a>
                    @endperm
                </div>
            </div>

            @if($user && $activeCompany && ($user->hasPermission('accounting.coa.view') || $user->hasPermission('accounting.expenses.view') || $user->hasPermission('accounting.gl.entries.view') || $user->hasPermission('accounting.gl.journals.view') || $user->hasPermission('accounting.posting_groups.view') || $user->hasPermission('accounting.reports.trial_balance')))
            <div>
                <div class="px-3 mb-2 text-[10px] font-semibold uppercase tracking-wider text-slate-500">ERP Accounting</div>
                <div class="space-y-1">
                    @perm('accounting.expenses.view')
                    <a href="{{ route('accounting.expenses') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('accounting.expenses') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                        Petty Cash &amp; Expenses
                    </a>
                    @endperm

                    @perm('accounting.coa.view')
                    <a href="{{ route('accounting.coa') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('accounting.coa') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h10M4 18h6"/></svg>
                        Chart of Accounts
                    </a>
                    @endperm

                    @feature('advanced_accounting_ui')
                        @perm('accounting.posting_groups.view')
                        <a href="{{ route('accounting.posting-setup') }}"
                           class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('accounting.posting-setup') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7"/></svg>
                            Posting Groups Matrix
                        </a>
                        @endperm

                        @perm('accounting.gl.journals.view')
                        <a href="{{ route('accounting.journals') }}"
                           class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('accounting.journals') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            General Journal
                        </a>
                        @endperm

                        @perm('accounting.gl.entries.view')
                        <a href="{{ route('accounting.gl-entries') }}"
                           class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('accounting.gl-entries') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                            G/L Entries & Registers
                        </a>
                        @endperm
                    @endfeature

                    @perm('accounting.reports.trial_balance')
                    <a href="{{ route('accounting.statements') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('accounting.statements') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Financial Statements
                    </a>
                    @endperm
                </div>
            </div>
            @endif

            @if($user && $activeCompany && ($user->hasPermission('pos.terminal.access') || $user->hasPermission('pos.shifts.open') || $user->hasPermission('pos.tables.manage')))
            <div>
                <div class="px-3 mb-2 text-[10px] font-semibold uppercase tracking-wider text-slate-500">POS &amp; Bar Sales</div>
                <div class="space-y-1">
                    @perm('pos.terminal.access')
                    <a href="{{ route('pos.terminal') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('pos.terminal') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                        POS Terminal
                    </a>
                    @endperm

                    @feature('table_waiter_service')
                        @perm('pos.tables.manage')
                        <a href="{{ route('pos.tables') }}"
                           class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('pos.tables') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                            Tables &amp; Open Tabs
                        </a>
                        @endperm
                    @endfeature

                    @perm('pos.shifts.open')
                    <a href="{{ route('pos.shifts') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('pos.shifts') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Cashier Shifts
                    </a>
                    @endperm

                    @perm('pos.terminal.access')
                    <a href="{{ route('pos.sales') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('pos.sales') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Sales &amp; Receipts
                    </a>
                    @endperm
                </div>
            </div>
            @endif

            @perm('inventory.items.view')
            <div>
                <div class="px-3 mb-2 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Inventory</div>
                <div class="space-y-1">
                    <a href="{{ route('inventory.ledger') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('inventory.ledger') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                        Items, ILE & Value Entries
                    </a>
                    @feature('recipes_tots_pours')
                        @perm('inventory.recipes.view')
                        <a href="{{ route('inventory.recipes') }}"
                           class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('inventory.recipes') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/></svg>
                            Recipes &amp; Tots
                        </a>
                        @endperm
                    @endfeature
                </div>
            </div>
            @endperm

            @feature('purchasing_suppliers')
                @perm('purchasing.vendors.view')
                <div>
                    <div class="px-3 mb-2 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Purchasing</div>
                    <a href="{{ route('purchasing.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('purchasing.index') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                        Suppliers &amp; POs
                    </a>
                </div>
                @endperm
            @endfeature

            <div>
                <div class="px-3 mb-2 text-[10px] font-semibold uppercase tracking-wider text-slate-500">Administration</div>
                <div class="space-y-1">
                    @perm('company.list')
                    <a href="{{ route('companies.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('companies.index') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        Companies & Copy
                    </a>
                    @endperm

                    @perm('core.features.manage')
                    <a href="{{ route('features.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('features.index') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                        Features & Tier
                    </a>
                    @endperm

                    @perm('security.roles.view')
                    <a href="{{ route('security.roles') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('security.roles') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        Roles & Pyramid Perms
                    </a>
                    @endperm

                    @perm('security.users.view')
                    <a href="{{ route('security.users') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg transition {{ request()->routeIs('security.users') ? 'bg-emerald-600/20 text-emerald-300 font-medium' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                        Users & Access
                    </a>
                    @endperm
                </div>
            </div>

        </nav>

        <div class="p-4 border-t border-slate-800 text-xs">
            <div class="font-medium text-white truncate">{{ $user?->name }}</div>
            <div class="text-slate-400 truncate">{{ $userRoles ?: 'No Role' }}</div>
            <div class="mt-3 space-y-1.5">
                <button type="button" @click="passwordModalOpen = true; sidebarOpen = false"
                        class="w-full py-1.5 px-3 rounded-md bg-slate-800/80 hover:bg-slate-700 text-slate-200 transition text-left flex items-center justify-between">
                    <span>Change Password</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                </button>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full py-1.5 px-3 rounded-md bg-slate-800 hover:bg-slate-700 text-slate-200 transition text-left flex items-center justify-between">
                        <span>Sign Out</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- Main column -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- Topbar -->
        <header class="h-16 bg-white border-b border-slate-200 px-4 lg:px-6 flex items-center justify-between gap-3 sticky top-0 z-30">
            <div class="flex items-center gap-3 min-w-0">
                <button @click="sidebarOpen = true" class="lg:hidden p-2 rounded-md text-slate-600 hover:bg-slate-100">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>

                <!-- Company switcher -->
                @if($activeCompany)
                @php
                    $canSwitchCompany = $user && $user->hasPermission('company.switch', $activeCompany) && $userCompanies->count() > 1;
                @endphp
                @if($canSwitchCompany)
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" @click.away="open = false"
                            class="flex items-center gap-2 px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-sm transition max-w-[260px] sm:max-w-none">
                        <span class="font-semibold text-slate-800 truncate">{{ $activeCompany->name }}</span>
                        @if($activeCompany->is_demo)
                            <span class="shrink-0 text-[10px] font-bold uppercase px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Demo</span>
                        @endif
                        <svg class="w-4 h-4 text-slate-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>

                    <div x-show="open" x-cloak
                         class="absolute left-0 mt-2 w-72 bg-white border border-slate-200 rounded-xl shadow-lg py-1.5 z-50">
                        <div class="px-3 py-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Switch Company</div>
                        @foreach($userCompanies as $comp)
                            <form method="POST" action="{{ route('company.switch', $comp) }}">
                                @csrf
                                <button type="submit"
                                        class="w-full px-3 py-2 text-left text-sm flex items-center justify-between hover:bg-slate-50 {{ $comp->id === $activeCompany->id ? 'bg-emerald-50 text-emerald-800 font-medium' : 'text-slate-700' }}">
                                    <span class="truncate">
                                        <span class="font-mono text-xs text-slate-400 mr-1">{{ $comp->code }}</span>
                                        {{ $comp->name }}
                                    </span>
                                    @if($comp->is_demo)
                                        <span class="text-[10px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 font-semibold">DEMO</span>
                                    @endif
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>
                @else
                <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 text-sm max-w-[260px] sm:max-w-none">
                    <span class="font-semibold text-slate-800 truncate">{{ $activeCompany->name }}</span>
                    @if($activeCompany->is_demo)
                        <span class="shrink-0 text-[10px] font-bold uppercase px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Demo</span>
                    @endif
                </div>
                @endif
                @endif

                <span class="hidden sm:inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $activeCompany?->experience_tier === 'simple_pos' ? 'bg-sky-100 text-sky-800' : 'bg-indigo-100 text-indigo-800' }}">
                    {{ $tierLabel }}
                </span>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                @perm('accounting.gl.entries.navigate')
                <a href="{{ route('accounting.gl-entries') }}"
                   class="hidden md:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-50">
                    <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    Find Entries
                </a>
                @endperm
                <span class="hidden sm:inline text-xs font-mono px-2 py-1 rounded bg-slate-100 text-slate-600">{{ $activeCompany?->currency_code ?? 'KES' }}</span>
            </div>
        </header>

        <!-- Flash messages -->
        @if(session('status'))
            <div class="mx-4 lg:mx-6 mt-4 px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
                {{ session('status') }}
            </div>
        @endif

        <!-- Content -->
        <main class="flex-1 p-4 lg:p-6 pb-20 lg:pb-6">
            {{ $slot }}
        </main>
    </div>
</div>

<!-- Mobile Bottom Navigation Bar -->
<nav class="lg:hidden fixed bottom-0 inset-x-0 z-40 bg-white border-t border-slate-200 flex items-center justify-around min-h-16 px-1 pb-[env(safe-area-inset-bottom)] text-[10px] font-semibold text-slate-500 shadow-lg">
    <a href="{{ route('dashboard') }}" class="flex flex-col items-center justify-center gap-0.5 flex-1 h-full {{ request()->routeIs('dashboard') ? 'text-emerald-700' : '' }}">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0h6"/></svg>
        Home
    </a>
    @perm('reporting.dashboard.view')
    <a href="{{ route('reporting.analytics') }}" class="flex flex-col items-center justify-center gap-0.5 flex-1 h-full {{ request()->routeIs('reporting.analytics') ? 'text-emerald-700' : '' }}">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/></svg>
        BI Studio
    </a>
    @endperm
    @perm('reporting.qa.ask')
    <a href="{{ route('reporting.qa') }}" class="flex flex-col items-center justify-center gap-0.5 flex-1 h-full {{ request()->routeIs('reporting.qa') ? 'text-emerald-700' : '' }}">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
        Q&amp;A
    </a>
    @endperm
    @perm('pos.terminal.access')
    <a href="{{ route('pos.terminal') }}" class="flex flex-col items-center justify-center gap-0.5 flex-1 h-full {{ request()->routeIs('pos.terminal') ? 'text-emerald-700' : '' }}">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
        POS
    </a>
    @endperm
    <button @click="sidebarOpen = true" class="flex flex-col items-center justify-center gap-0.5 flex-1 h-full">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
        Menu
    </button>
</nav>

@include('partials.pwa-install-banner')

<!-- Change Password Modal -->
<div x-show="passwordModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
    <div @click.away="passwordModalOpen = false" class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
        <div class="px-6 py-4 bg-slate-900 text-white flex justify-between items-center">
            <h3 class="font-bold text-sm">Change Your Password</h3>
            <button type="button" @click="passwordModalOpen = false" class="text-slate-400 hover:text-white">✕</button>
        </div>
        <form method="POST" action="{{ route('account.password.update') }}" class="p-6 space-y-4 text-sm">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Current Password</label>
                <input name="current_password" type="password" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                @error('current_password') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">New Password (min 8 chars)</label>
                <input name="password" type="password" required minlength="8" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                @error('password') <div class="text-xs text-rose-600 mt-1">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Confirm New Password</label>
                <input name="password_confirmation" type="password" required minlength="8" class="w-full rounded-lg border border-slate-300 px-3 py-2">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="passwordModalOpen = false" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-semibold hover:bg-emerald-700">Update Password</button>
            </div>
        </form>
    </div>
</div>

@livewireScripts
</body>
</html>
