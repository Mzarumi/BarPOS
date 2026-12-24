<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-900">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    @include('partials.pwa-head')
    <title>Choose New Password · BarPOS ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex items-center justify-center p-4 bg-gradient-to-br from-slate-950 via-slate-900 to-emerald-950">
    <div id="global-progress-bar" aria-hidden="true"></div>
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl overflow-hidden">
        <div class="bg-slate-900 px-8 py-6 text-white flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-500 text-slate-950 font-black flex items-center justify-center text-base">
                BP
            </div>
            <div>
                <h1 class="text-lg font-bold tracking-tight">Choose New Password</h1>
                <p class="text-xs text-emerald-400">BarPOS ERP Account Recovery</p>
            </div>
        </div>

        <form method="POST" action="{{ route('password.update') }}" class="p-8 space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            @if($errors->any())
                <div class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                    {{ $errors->first() }}
                </div>
            @endif

            <div>
                <label for="email" class="block text-sm font-medium text-slate-700 mb-1">Email Address</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 outline-none">
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-slate-700 mb-1">New Password (min 8 chars)</label>
                <input id="password" name="password" type="password" required minlength="8" autofocus
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 outline-none">
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-medium text-slate-700 mb-1">Confirm New Password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 outline-none">
            </div>

            <button type="submit"
                    class="w-full py-2.5 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm shadow transition">
                Save New Password
            </button>
        </form>
    </div>
</body>
</html>
