// Pass paths to CookieConsent UMD and WP Consent API JS. Requires jsdom.
const {JSDOM} = require('jsdom');
const assert = require('node:assert/strict');
const read = path => require('fs').readFileSync(path, 'utf8');
const cc = read(process.argv[2]);
const wp = read(process.argv[3]);
const assets = __dirname + '/../cookieconsent-loader/assets/';
async function visit({gtm = false, failure = '', signal = true, profile = true, supported = true, enabled = true, preview = false, cookie = '', prior = '', active = true, fallback = 'optin', mode = 'opt-out'} = {}) {
    const {window: w} = new JSDOM('<div id="ccload-result"></div>', {runScripts:'dangerously', url:'https://test.example.org/'});
    const script = source => {
        const el = w.document.createElement('script');
        el.textContent = source;
        w.document.head.appendChild(el);
        return el;
    };
    if (cookie) w.document.cookie = cookie;
    if (prior) w.document.cookie = 'wp_statistics=' + prior;
    Object.defineProperty(w.navigator, 'globalPrivacyControl', {value: signal});
    w.consent_api = {consent_type:fallback, waitfor_consent_hook:true, cookie_prefix:'wp', cookie_expiration:30};
    script(cc);
    if (failure === 'blocked') {
        Object.defineProperty(w.document, 'cookie', {get() { return ''; }, set() {}});
    }
    if (failure === 'stale') {
        w.document.cookie = 'wp_marketing=allow';
        const descriptor = Object.getOwnPropertyDescriptor(w.Document.prototype, 'cookie');
        Object.defineProperty(w.document, 'cookie', {
            get() { return descriptor.get.call(this); },
            set(value) { if (!value.startsWith('wp_')) descriptor.set.call(this, value); }
        });
    }
    const delayed = ['late', 'timeout', 'choice'].includes(failure);
    if (active && !delayed) script(wp);
    if (failure === 'throw') w.wp_set_consent = () => { throw new Error('storage unavailable'); };
    const events = [];
    w.document.addEventListener('wp_consent_type_defined', () => events.push({
        mode:w.wp_consent_type, cookies:w.document.cookie, marketing:w.wp_has_consent?.('marketing')
    }));
    w.ccloadConsent = {active, supported, preview, simulate:preview, gpc:{enabled,
        categories:{marketing:'deny', preferences:'allow', statistics:'unchanged'}}};
    script(read(assets + 'consent.js'));
    let config = read(assets + 'cookieconsent.config.dist.js');
    if (gtm) {
        config = config.replace(/^CookieConsent\.run\(ccConfig\);$/m, '')
            .replace(/^\/\*$|^\*\/$/gm, '');
    }
    script(config.replace("mode: 'opt-in'", "mode: '" + mode + "'")
        .replace('respectGpc: false', 'respectGpc: ' + profile)
        .replace('CookieConsent.run(ccConfig)', 'window.done = CookieConsent.run(ccConfig)'));
    await w.done;
    assert.equal(w.cookieConsentReady, gtm ? true : undefined);
    assert.equal((w.dataLayer || []).filter(item => item.event === "cookieconsent_ready").length, gtm ? 1 : 0);
    await new Promise(resolve => setTimeout(resolve, 10));
    if (delayed) {
        assert.equal(events.length, 0);
        if (failure === 'choice') w.CookieConsent.acceptCategory('all');
        const notified = new Promise(resolve => w.document.addEventListener('wp_consent_type_defined', resolve, {once:true}));
        if (failure !== 'timeout') script(wp);
        await Promise.race([notified, new Promise(resolve => w.setTimeout(resolve, 3000))]);
        if (failure === 'timeout') {
            w.document.cookie = 'wp_marketing=allow';
            const tag = script(wp);
            tag.dispatchEvent(new w.Event('load'));
        }
    }
    if (failure) {
        assert.equal(events.length, 1, failure);
        const recovered = failure === 'late' || failure === 'choice';
        assert.equal(w.wp_consent_type, recovered ? 'optout' : 'optin', failure);
        assert.equal(!!w.ccloadConsent.syncError, !recovered, failure);
        if (failure === 'late') assert.match(events[0].cookies, /wp_marketing=deny/);
        if (failure === 'choice') {
            assert.ok(w.CookieConsent.validConsent());
            assert.doesNotMatch(w.document.cookie, /wp_marketing=deny/);
        } else {
            assert.equal(w.wp_has_consent('marketing'), false, failure);
        }
        if (failure === 'stale') {
            assert.match(w.document.cookie, /wp_marketing=allow/);
            assert.ok(w.wp_has_consent('statistics'));
            w.CookieConsent.acceptCategory('all');
            assert.ok(w.wp_has_consent('marketing'));
        }
        return w;
    }
    assert.equal(w.CookieConsent.getConfig('mode'), mode);
    assert.equal(events.length, active ? 1 : 0);
    if (active) {
        assert.equal(w.wp_fallback_consent_type, fallback);
        assert.equal(events[0].mode, mode.replace('-', ''));
        if (signal === true && profile && supported && enabled && !cookie && !preview) {
            assert.match(events[0].cookies, /wp_marketing=deny/);
            assert.equal(events[0].marketing, false);
        }
        if (signal === false && !preview) assert.equal(events[0].marketing, mode === 'opt-out');
    }
    return w;
}
(async () => {
    // Leave unchanged must preserve the stored choice, even when it differs from the profile default.
    for (const mode of ['opt-in', 'opt-out']) {
        for (const fallback of ['optin', 'optout']) {
            for (const prior of ['', 'allow', 'deny']) {
                const page = await visit({mode, fallback, prior});
                assert.equal(page.wp_has_consent('statistics'), prior ? prior === 'allow' : mode === 'opt-out');
                assert.equal(page.consent_api_get_cookie('wp_statistics'), prior);
                assert.equal(page.wp_has_consent('preferences'), true);
                assert.equal(page.wp_has_consent('marketing'), false);
                page.close();
            }
        }
    }
    const w = await visit({gtm: true});
    w.ccload_consent_api_mapping = {necessary:'functional', analytics:'statistics', marketing:'marketing'};
    assert.match(w.document.cookie, /wp_marketing=deny/);
    assert.match(w.document.cookie, /wp_preferences=allow/);
    assert.doesNotMatch(w.document.cookie, /wp_statistics|cc_cookie/);
    w.CookieConsent.acceptCategory('all');
    assert.equal(w.wp_has_consent('marketing'), true);
    assert.match(w.document.cookie, /wp_statistics=allow/);
    const cookie = w.document.cookie.split('; ').find(x => x.startsWith('cc_cookie='));
    assert.ok(cookie);
    w.close();
    for (const options of [{mode:'opt-in',signal:false,fallback:'optout'}, {mode:'opt-in',signal:false}, {cookie}, {signal:false}, {signal:'true'}, {profile:false}, {supported:false},
        {enabled:false}, {active:false}, {preview:true, signal:false}]) {
        const page = await visit(options);
        if (options.cookie) assert.ok(page.CookieConsent.validConsent());
        assert.doesNotMatch(page.document.cookie, /wp_/, JSON.stringify(options));
        if (options.preview) assert.match(page.document.body.textContent, /marketing deny/);
        page.close();
    }
    console.log('PASS GPC integration', process.argv[2]);
    for (const failure of ['late', 'blocked', 'stale', 'throw', 'choice', 'timeout']) {
        const page = await visit({failure, fallback:'optout', prior:'allow'});
        page.close();
        console.log('PASS', failure);
    }
})();
