(function (api, settings) {
    'use strict';
    if (!api || typeof api.run !== 'function' || !settings) return;

    const actions = Object.entries(settings.gpc.categories).filter(([, value]) => value !== 'unchanged');
    const denials = actions.filter(([, value]) => value === 'deny').map(([category]) => category);
    let started = false;

    function applicable() {
        return settings.active && settings.supported && settings.gpc.enabled &&
            api.getConfig('respectGpc') === true && api.validConsent() === false &&
            (navigator.globalPrivacyControl === true || (settings.preview && settings.simulate));
    }

    function ready() {
        return typeof window.wp_set_consent === 'function' && typeof window.wp_has_consent === 'function';
    }

    function announce(mode, error) {
        settings.syncError = error || '';
        if (error) console.warn('CookieConsent Loader: ' + error);
        window.wp_consent_type = mode;
        document.dispatchEvent(new CustomEvent('wp_consent_type_defined'));
    }

    function preview() {
        const panel = document.getElementById('ccload-result');
        if (!panel) return;
        const predicted = applicable() && ready() ? actions.map(pair => pair.join(' ')) : [];
        panel.textContent = 'Browser GPC ' + (navigator.globalPrivacyControl === true) +
            ' · respectGpc ' + (api.getConfig('respectGpc') === true) +
            ' · valid consent ' + api.validConsent() +
            ' · ' + (settings.simulate ? 'Simulated GPC' : 'Actual signal') +
            ' would send ' + (predicted.join(', ') || 'no updates') +
            ' · Dry run only. Cookie writes are not tested.';
    }

    function denialSaved(category) {
        // A false lookup under opt-in alone cannot distinguish a missing cookie from a denial.
        const prefix = window.consent_api?.cookie_prefix;
        if (!prefix || window.wp_has_consent(category) !== false) return false;
        const name = prefix + '_' + category + '=';
        const stored = document.cookie.split(';').find(item => item.trim().startsWith(name));
        return stored?.trim() === name + 'deny';
    }

    function protectDenials() {
        // Opt-in alone cannot override a stale allow cookie. Limit this page-only
        // safeguard to configured denials until CookieConsent records a choice.
        const original = window.wp_has_consent;
        if (typeof original !== 'function') {
            // An optimiser may inject the API after timeout. No more polling or mode events.
            function onScript(event) {
                if (event.target?.tagName !== 'SCRIPT' || typeof window.wp_has_consent !== 'function') return;
                document.removeEventListener('load', onScript, true);
                if (applicable()) protectDenials();
            }
            document.addEventListener('load', onScript, true);
            return;
        }
        // Only wrap the reader if opt-in alone still allows a denied category.
        try {
            if (denials.every(category => original.call(window, category) === false)) return;
        } catch {
            // Storage access itself may throw.
        }
        function guarded(category) {
            if (api.validConsent()) {
                if (window.wp_has_consent === guarded) window.wp_has_consent = original;
            } else if (denials.includes(category)) {
                return false;
            }
            return original.apply(this, arguments);
        }
        window.wp_has_consent = guarded;
    }

    function publish() {
        if (settings.preview) preview();
        if (!settings.active) return;
        const mode = api.getConfig('mode');
        if (mode !== 'opt-in' && mode !== 'opt-out') return;
        if (settings.preview && applicable() && denials.length && !ready()) {
            announce('optin', 'WP Consent API unavailable after 2 seconds. Dry run predicts opt-in.');
            return;
        }
        if (!settings.preview && applicable() && actions.length) {
            let failure = '';
            if (!ready()) {
                failure = 'WP Consent API unavailable after 2 seconds.';
            } else {
                // Do not let change listeners observe an implicit grant during writes.
                if (denials.length) window.wp_consent_type = 'optin';
                for (const [category, value] of actions) {
                    try {
                        window.wp_set_consent(category, value);
                    } catch {
                        failure = 'WP Consent API could not store a GPC action.';
                    }
                }
                try {
                    if (!denials.every(denialSaved)) failure = 'GPC denial could not be verified.';
                } catch {
                    failure = 'GPC denial could not be verified.';
                }
            }
            if (failure && denials.length) {
                window.wp_consent_type = 'optin';
                protectDenials();
                announce('optin', failure + ' Using opt-in for this page.');
                return;
            }
            if (failure) console.warn('CookieConsent Loader: ' + failure);
        }
        announce(mode === 'opt-out' ? 'optout' : 'optin');
    }

    async function initialise() {
        if (started) return;
        started = true;
        // Recheck consent after waiting. A visitor can choose while the API loads.
        if (actions.length && applicable() && !ready()) {
            if (!settings.preview && denials.length) window.wp_consent_type = 'optin';
            const deadline = Date.now() + 2000;
            while (!ready() && Date.now() < deadline) {
                await new Promise(resolve => setTimeout(resolve, 50));
            }
        }
        publish();
    }

    const run = api.run;
    api.run = function (...args) {
        const result = run.apply(this, args);
        Promise.resolve(result).then(initialise).catch(() => console.warn('CookieConsent Loader could not synchronise the consent mode.'));
        return result;
    };
})(window.CookieConsent, window.ccloadConsent);
