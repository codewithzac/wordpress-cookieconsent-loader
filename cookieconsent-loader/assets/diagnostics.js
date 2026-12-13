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
        const mode = window.wp_consent_type;
        const loaded = window.CookieConsent?.getConfig?.('mode');
        panel.textContent = 'WP Consent API in PHP ' + (active ? 'active' : 'inactive') +
            ' · CookieConsent ' + (loaded || 'pending') +
            (active ? ' · PHP fallback ' + (window.wp_fallback_consent_type || 'unset') +
                ' · WP mode ' + (mode || 'pending') : '') +
            (missing.length ? ' · Missing in browser — ' + missing.join(', ') +
                '. Check script errors, optimisation and page caches.' : ' · Expected browser APIs available');
        if (window.ccloadConsent?.syncError) panel.textContent += " · " + window.ccloadConsent.syncError;
        if (active && window.navigator?.cookieEnabled === false) panel.textContent += " · Browser cookies disabled. GPC denials may require opt-in fallback.";
        if (active && mode && loaded && mode !== loaded.replace('-', '')) {
            panel.textContent += ' · WP and CookieConsent modes differ';
        }
    }
    document.addEventListener('wp_consent_type_defined', inspect);
    if (document.readyState === 'complete') inspect();
    else window.addEventListener('load', inspect, {once: true});
})();
