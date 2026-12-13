(function (settings) {
    'use strict';

    function read(root, path) {
        if (!path) return undefined;
        try {
            for (const part of path.split('.')) {
                if (['__proto__', 'prototype', 'constructor'].includes(part) ||
                    root == null || !Object.prototype.hasOwnProperty.call(root, part)) return undefined;
                root = root[part];
            }
            return root;
        } catch {
            return undefined;
        }
    }

    async function locationFields(paths) {
        if (!paths) return {};
        const deadline = Date.now() + 500;
        let fields;
        do {
            const data = read(window, paths.object);
            const country = read(data, paths.country);
            const region = read(data, paths.region);
            fields = {};
            if (typeof country === 'string' && /^[a-z]{2}$/i.test(country.trim())) fields.country = country.trim();
            if (typeof region === 'string' && /^([a-z]{2}-)?[a-z0-9]{1,3}$/i.test(region.trim())) fields.region = region.trim();
            if (fields.country && (!paths.region || fields.region)) break;
            await new Promise(resolve => setTimeout(resolve, 25));
        } while (Date.now() < deadline);
        return fields;
    }

    async function resolve() {
        const fields = await locationFields(settings.paths);
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 2500);
        try {
            const response = await fetch(settings.endpoint, {
                method: 'POST', mode: 'same-origin', credentials: 'same-origin', cache: 'no-store',
                headers: {'Content-Type': 'application/json'}, body: JSON.stringify(fields), signal: controller.signal
            });
            if (!response.ok) return '';
            const {id} = await response.json();
            return typeof id === 'string' && /^[a-f0-9]{64}$/.test(id) ? id : '';
        } finally {
            clearTimeout(timer);
        }
    }

    function load(id) {
        const script = document.createElement('script');
        script.src = id ? settings.base + 'cookieconsent.region.' + id + '.js' : settings.fallback;
        if (id) script.onerror = () => load('');
        document.head.appendChild(script);
    }

    resolve().catch(() => '').then(load);
})(window.ccloadRegions);
