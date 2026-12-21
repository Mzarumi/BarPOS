<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-900">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    @include('partials.pwa-head')
    <title>Sign In · BarPOS ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex items-center justify-center p-4 bg-gradient-to-br from-slate-950 via-slate-900 to-emerald-950">
    <div id="global-progress-bar" aria-hidden="true"></div>
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl overflow-hidden">
        <div class="bg-slate-900 px-8 py-6 text-white">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-500 text-slate-950 font-black flex items-center justify-center text-base">
                    BP
                </div>
                <div>
                    <h1 class="text-lg font-bold tracking-tight">BarPOS ERP</h1>
                    <p class="text-xs text-emerald-400">Enterprise Accounting &amp; Multi-Company POS</p>
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('login.attempt') }}" class="p-8 space-y-5">
            @csrf

            @if($errors->any())
                <div class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                    {{ $errors->first() }}
                </div>
            @endif

            <div>
                <label for="email" class="block text-sm font-medium text-slate-700 mb-1">Email Address</label>
                <input id="email" name="email" type="email" value="{{ old('email', 'admin@cronus.co.ke') }}" required autofocus
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 outline-none">
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-slate-700 mb-1">Password</label>
                <input id="password" name="password" type="password" required
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 outline-none">
            </div>

            <div class="flex items-center justify-between text-xs text-slate-600">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" name="remember" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    Remember me
                </label>
                @if($demoCompany)
                    <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold">CRONUS Demo Ready</span>
                @endif
            </div>

            <button type="submit"
                    class="w-full py-2.5 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm shadow transition">
                Sign In to Workspace
            </button>

            <div class="pt-4 border-t border-slate-100 text-xs text-slate-600 space-y-1.5">
                <div class="font-semibold text-slate-800">CRONUS Demo Accounts (password: <code class="font-mono bg-slate-100 px-1 rounded">password</code>)</div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-1 text-[11px] font-mono text-slate-500">
                    <div>admin@cronus.co.ke (Super)</div>
                    <div>owner@cronus.co.ke (Owner)</div>
                    <div>accountant@cronus.co.ke</div>
                    <div>cashier@cronus.co.ke</div>
                </div>
            </div>
        </form>
    </div>
    @include('partials.pwa-install-banner')
</body>
</html>
