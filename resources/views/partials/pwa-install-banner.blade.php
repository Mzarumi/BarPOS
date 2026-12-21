<!-- PWA Install Banner (Android Chrome / Desktop + iOS Safari hint) -->
<div id="pwa-install-banner"
     class="hidden fixed bottom-20 lg:bottom-5 left-3 right-3 sm:left-auto sm:right-5 sm:w-96 z-50 rounded-2xl bg-slate-900 text-white border border-emerald-500/40 shadow-2xl p-4"
     role="dialog" aria-label="Install BarPOS ERP App">
    <div class="flex items-start gap-3">
        <img src="{{ asset('icons/icon-192x192.png') }}" alt="BarPOS ERP" class="w-11 h-11 rounded-xl shrink-0 shadow">
        <div class="flex-1 min-w-0">
            <div class="text-sm font-bold leading-tight">Install BarPOS ERP</div>
            <p id="pwa-install-desc" class="text-xs text-slate-300 mt-0.5 leading-snug">
                Add to your home screen for full-screen POS &amp; mobile analytics.
            </p>
            <div class="flex items-center gap-2 mt-3">
                <button id="pwa-install-btn" type="button"
                        class="px-3.5 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-xs font-extrabold transition">
                    Install App
                </button>
                <button id="pwa-install-dismiss" type="button"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-400 hover:text-white transition">
                    Not now
                </button>
            </div>
        </div>
        <button id="pwa-install-close" type="button" aria-label="Close install banner" class="text-slate-400 hover:text-white text-sm leading-none">
            ✕
        </button>
    </div>
</div>
