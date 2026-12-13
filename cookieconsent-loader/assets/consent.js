(function (api, settings) {
    'use strict';
    if (!api || typeof api.run !== 'function') return;

    function sync() {
        const panel = settings.preview && document.getElementById('ccload-result');
        const signal = navigator.globalPrivacyControl === true;
        const enabled = typeof api.getConfig === 'function' && api.getConfig('respectGpc') === true;
        const valid = typeof api.validConsent === 'function' ? api.validConsent() : null;
        const ready = settings.active && settings.supported && settings.gpc.enabled &&
            enabled && valid === false && typeof window.wp_set_consent === 'function';
        const actions = Object.entries(settings.gpc.categories).filter(([, value]) => value !== 'unchanged');
        if (settings.preview) {
            if (panel) {
                const predicted = ready && (settings.simulate || signal) ? actions.map(pair => pair.join(' ')) : [];
                panel.textContent = 'Browser GPC ' + signal + ' · respectGpc ' + enabled +
                    ' · valid consent ' + (valid ?? 'unknown') + ' · WP setter ' + typeof window.wp_set_consent +
                    ' · ' + (settings.simulate ? 'Simulated GPC' : 'Actual signal') +
                    ' would send ' + (predicted.join(', ') || 'no updates');
            }
            return;
        }
        if (ready && signal) {
            for (const [category, value] of actions) window.wp_set_consent(category, value);
        }
    }

    let published = false;
    function publish() {
        if (published || !settings.active) return;
        const mode = api.getConfig('mode');
        if (mode !== 'opt-in' && mode !== 'opt-out') return;
        published = true;
        // Apply GPC before opt-out listeners can see an implicit grant.
        sync();
        window.wp_consent_type = mode === 'opt-out' ? 'optout' : 'optin';
        document.dispatchEvent(new CustomEvent('wp_consent_type_defined'));
    }

    const run = api.run;
    api.run = function (...args) {
        const result = run.apply(this, args);
        Promise.resolve(result).then(() => {
            if (!settings.active) {
                if (settings.preview) sync();
            } else if (typeof window.wp_set_consent !== 'function' && document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', publish, {once: true});
            } else {
                publish();
            }
        }).catch(() => console.warn('CookieConsent Loader could not synchronise the consent mode.'));
        return result;
    };
})(window.CookieConsent, window.ccloadConsent);
