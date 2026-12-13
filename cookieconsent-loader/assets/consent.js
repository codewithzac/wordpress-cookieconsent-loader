(function (api, settings) {
    'use strict';
    if (!api || typeof api.run !== 'function') return;

    function sync() {
        const panel = settings.preview && document.getElementById('ccload-result');
        const signal = navigator.globalPrivacyControl === true;
        const enabled = typeof api.getConfig === 'function' && api.getConfig('respectGpc') === true;
        const valid = typeof api.validConsent === 'function' ? api.validConsent() : null;
        const ready = settings.mode && settings.supported && settings.gpc.enabled &&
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

    const run = api.run;
    api.run = function (config, ...args) {
        const result = run.call(this, settings.mode ? Object.assign({}, config, {mode: settings.mode}) : config, ...args);
        if (settings.preview || (settings.supported && settings.gpc.enabled && navigator.globalPrivacyControl === true)) {
            Promise.resolve(result).then(() => {
                if (typeof window.wp_set_consent !== 'function' && document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', sync, {once: true});
                } else {
                    sync();
                }
            }, () => {});
        }
        return result;
    };
})(window.CookieConsent, window.ccloadConsent);
