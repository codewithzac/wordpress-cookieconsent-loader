// Admin preview only. Never call consent setters or change the browser signal.
(function () {
    'use strict';
    function inspect() {
        const panel = document.getElementById('ccload-runtime');
        if (!panel) return;
        const active = panel.dataset.active === '1';
        const missing = [];
        if (typeof window.CookieConsent?.run !== 'function') missing.push('CookieConsent');
        if (!window.ccloadConsent) missing.push('loader settings');
        if (active) {
            if (!window.consent_api) missing.push('consent_api');
            for (const name of ['wp_set_consent', 'wp_has_consent']) {
                if (typeof window[name] !== 'function') missing.push(name);
            }
        }
        const mode = window.wp_consent_type ?? window.wp_fallback_consent_type;
        panel.textContent = 'WP Consent API in PHP ' + (active ? 'active' : 'inactive') +
            (active ? ' · WP mode ' + (mode || 'unset') : '') +
            (missing.length ? ' · Missing in browser — ' + missing.join(', ') +
                '. Check script errors, optimisation and page caches.' : ' · Expected browser APIs available');
        if (active && mode && window.ccloadConsent?.mode && mode !== window.ccloadConsent.mode.replace('-', '')) {
            panel.textContent += ' · WP and loader modes differ';
        }
    }
    if (document.readyState === 'complete') inspect();
    else window.addEventListener('load', inspect, {once: true});
})();
