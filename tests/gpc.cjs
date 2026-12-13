// Pass paths to CookieConsent UMD and WP Consent API JS. Requires jsdom.
const {JSDOM} = require('jsdom');
const assert = require('node:assert/strict');
const read = path => require('fs').readFileSync(path, 'utf8');
const cc = read(process.argv[2]);
const wp = read(process.argv[3]);
const assets = __dirname + '/../cookieconsent-loader/assets/';
async function visit({signal = true, profile = true, supported = true, enabled = true, preview = false, cookie = '', active = true} = {}) {
    const {window: w} = new JSDOM('<div id="ccload-result"></div>', {runScripts:'dangerously', url:'https://test.example.org/'});
    const script = source => {
        const el = w.document.createElement('script');
        el.textContent = source;
        w.document.head.appendChild(el);
    };
    if (cookie) w.document.cookie = cookie;
    Object.defineProperty(w.navigator, 'globalPrivacyControl', {value: signal});
    w.consent_api = {consent_type:'optout', cookie_prefix:'wp', cookie_expiration:30};
    script(cc);
    if (active) script(wp);
    w.ccloadConsent = {mode:'opt-out', supported, preview, simulate:preview, gpc:{enabled,
        categories:{marketing:'deny', preferences:'allow', statistics:'unchanged'}}};
    script(read(assets + 'consent.js'));
    script(read(assets + 'cookieconsent.config.dist.js').replace('respectGpc: false', 'respectGpc: ' + profile)
        .replace('CookieConsent.run(ccConfig)', 'window.done = CookieConsent.run(ccConfig)'));
    await w.done;
    await new Promise(resolve => setTimeout(resolve, 10));
    assert.equal(w.CookieConsent.getConfig('mode'), 'opt-out');
    return w;
}
(async () => {
    const w = await visit();
    assert.match(w.document.cookie, /wp_marketing=deny/);
    assert.match(w.document.cookie, /wp_preferences=allow/);
    assert.doesNotMatch(w.document.cookie, /wp_statistics|cc_cookie/);
    w.CookieConsent.acceptCategory('all');
    const cookie = w.document.cookie.split('; ').find(x => x.startsWith('cc_cookie='));
    assert.ok(cookie);
    w.close();
    for (const options of [{cookie}, {signal:false}, {signal:'true'}, {profile:false}, {supported:false},
        {enabled:false}, {active:false}, {preview:true, signal:false}]) {
        const page = await visit(options);
        if (options.cookie) assert.ok(page.CookieConsent.validConsent());
        assert.doesNotMatch(page.document.cookie, /wp_/, JSON.stringify(options));
        if (options.preview) assert.match(page.document.body.textContent, /marketing deny/);
        page.close();
    }
    console.log('PASS GPC integration', process.argv[2]);
})();
