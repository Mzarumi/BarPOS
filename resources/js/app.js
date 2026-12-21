import ApexCharts from 'apexcharts';

window.ApexCharts = ApexCharts;

function initGlobalLoadingFeedback() {
    let activeRequests = 0;
    let progressTimer = null;
    let activeButtons = new Set();

    const getBar = () => document.getElementById('global-progress-bar');

    const startProgress = () => {
        activeRequests += 1;
        const bar = getBar();
        if (!bar) return;

        clearTimeout(progressTimer);
        bar.classList.add('is-active');
        if (activeRequests === 1) {
            bar.style.width = '28%';
            progressTimer = setTimeout(() => {
                if (activeRequests > 0) bar.style.width = '72%';
            }, 120);
        }
    };

    const clearButtons = () => {
        activeButtons.forEach((btn) => {
            btn.classList.remove('is-loading');
            if (btn.dataset.barposSafetyTimer) {
                clearTimeout(Number(btn.dataset.barposSafetyTimer));
                delete btn.dataset.barposSafetyTimer;
            }
        });
        activeButtons.clear();
    };

    const finishProgress = () => {
        activeRequests = Math.max(0, activeRequests - 1);
        if (activeRequests > 0) return;

        clearTimeout(progressTimer);
        clearButtons();

        const bar = getBar();
        if (!bar) return;

        bar.style.width = '100%';
        progressTimer = setTimeout(() => {
            bar.classList.remove('is-active');
            setTimeout(() => {
                if (activeRequests === 0) bar.style.width = '0%';
            }, 180);
        }, 120);
    };

    const markButtonLoading = (btn) => {
        if (!btn || btn.disabled) return;
        btn.classList.add('is-loading');
        activeButtons.add(btn);

        const safety = setTimeout(() => {
            btn.classList.remove('is-loading');
            activeButtons.delete(btn);
        }, 6000);
        btn.dataset.barposSafetyTimer = String(safety);
    };

    // Instant feedback for Livewire actions & wire:submit forms
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const btn = target.closest('button');
        if (btn && !btn.disabled) {
            const hasWireClick = Array.from(btn.attributes).some((attr) => attr.name.startsWith('wire:click'));
            const inWireForm = btn.type === 'submit' && btn.closest('form[wire\\:submit]');
            if (hasWireClick || inWireForm) {
                markButtonLoading(btn);
            }
            return;
        }

        // Instant top bar for internal page navigation links
        const link = target.closest('a[href]');
        if (link) {
            const href = link.getAttribute('href') || '';
            const isBlank = link.target === '_blank';
            const isHash = href === '' || href.startsWith('#') || href.startsWith('javascript:');
            const isDownload = link.hasAttribute('download') || href.toLowerCase().includes('.csv');
            const isModified = event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;
            if (!isBlank && !isHash && !isDownload && !isModified && link.origin === window.location.origin) {
                startProgress();
            }
        }
    }, true);

    // Standard (non-Livewire) form submissions (Login, Switch Company, Sign Out)
    document.addEventListener('submit', (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target : null;
        if (!form || form.hasAttribute('wire:submit')) return;

        const submitBtn = event.submitter instanceof HTMLElement
            ? event.submitter
            : form.querySelector('button[type="submit"], button:not([type])');

        if (submitBtn) markButtonLoading(submitBtn);
        startProgress();
    }, true);

    // Hook Livewire 4 network commits (exact start/finish with zero artificial delay)
    document.addEventListener('livewire:init', () => {
        if (!window.Livewire || typeof window.Livewire.hook !== 'function') return;

        window.Livewire.hook('commit', ({ succeed, fail }) => {
            startProgress();
            succeed(() => finishProgress());
            fail(() => finishProgress());
        });
    });

    // Clear stuck bar if returning via browser Back/Forward cache
    window.addEventListener('pageshow', () => {
        activeRequests = 0;
        clearButtons();
        const bar = getBar();
        if (bar) {
            bar.classList.remove('is-active');
            bar.style.width = '0%';
        }
    });
}

initGlobalLoadingFeedback();

function initPwa() {
    if ('serviceWorker' in navigator && (window.isSecureContext || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js', { scope: '/' })
                .then((registration) => {
                    if (registration.waiting) {
                        registration.waiting.postMessage({ type: 'SKIP_WAITING' });
                    }
                    registration.addEventListener('updatefound', () => {
                        const newWorker = registration.installing;
                        if (!newWorker) return;
                        newWorker.addEventListener('statechange', () => {
                            if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                                newWorker.postMessage({ type: 'SKIP_WAITING' });
                            }
                        });
                    });
                })
                .catch((err) => console.warn('BarPOS SW registration skipped:', err));
        });
    }

    const banner = document.getElementById('pwa-install-banner');
    const installBtn = document.getElementById('pwa-install-btn');
    const dismissBtn = document.getElementById('pwa-install-dismiss');
    const closeBtn = document.getElementById('pwa-install-close');
    const descEl = document.getElementById('pwa-install-desc');
    if (!banner || !installBtn) return;

    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (isStandalone) return;

    const DISMISS_KEY = 'barpos_pwa_dismissed_at';
    const isRecentlyDismissed = () => {
        const ts = Number(localStorage.getItem(DISMISS_KEY) || 0);
        return ts > 0 && (Date.now() - ts) < 1000 * 60 * 60 * 24;
    };

    const hideBanner = (remember = false) => {
        banner.classList.add('hidden');
        if (remember) {
            try { localStorage.setItem(DISMISS_KEY, String(Date.now())); } catch (e) {}
        }
    };

    if (dismissBtn) dismissBtn.addEventListener('click', () => hideBanner(true));
    if (closeBtn) closeBtn.addEventListener('click', () => hideBanner(true));

    let deferredPrompt = null;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;
        if (!isRecentlyDismissed()) {
            banner.classList.remove('hidden');
        }
    });

    installBtn.addEventListener('click', async () => {
        if (!deferredPrompt) {
            hideBanner(true);
            return;
        }
        deferredPrompt.prompt();
        try {
            const { outcome } = await deferredPrompt.userChoice;
            if (outcome === 'accepted') {
                hideBanner(true);
            }
        } catch (e) {}
        deferredPrompt = null;
    });

    window.addEventListener('appinstalled', () => {
        hideBanner(true);
        deferredPrompt = null;
    });

    // iOS Safari manual "Add to Home Screen" hint (no beforeinstallprompt event on iOS)
    const ua = window.navigator.userAgent;
    const isIos = /iPad|iPhone|iPod/.test(ua) && !window.MSStream;
    const isSafari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS/.test(ua);
    if (isIos && isSafari && !isRecentlyDismissed() && descEl) {
        descEl.textContent = 'Tap the Share button in Safari, then choose "Add to Home Screen".';
        installBtn.textContent = 'Got it';
        banner.classList.remove('hidden');
    }
}

initPwa();
