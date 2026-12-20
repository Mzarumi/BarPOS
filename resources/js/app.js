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
