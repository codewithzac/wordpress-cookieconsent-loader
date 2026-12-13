// The preview must still explain a missing API when the consent bridge cannot run.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const script = require('node:fs').readFileSync(__dirname + '/../cookieconsent-loader/assets/diagnostics.js', 'utf8');
function inspect(window, active = '1') {
    const panel = {dataset: {active}};
    vm.runInNewContext(script, {window, document: {addEventListener() {}, readyState: 'complete', getElementById: () => panel}});
    return panel.textContent;
}
const missing = inspect({});
for (const name of ['CookieConsent', 'loader settings', 'consent_api', 'wp_set_consent', 'wp_has_consent']) {
    assert.ok(missing.includes(name));
}
const runtime = {CookieConsent: {run() {}, getConfig: () => 'opt-in'}, ccloadConsent: {mode: 'opt-in'}};
assert.match(inspect(runtime, '0'), /inactive · CookieConsent opt-in · Expected browser APIs available/);
Object.assign(runtime, {
    consent_api: {}, wp_consent_type:'optin', wp_fallback_consent_type: 'optin',
    wp_set_consent() { assert.fail('Preview must never set consent'); },
    wp_has_consent() {}
});
assert.match(inspect(runtime), /WP mode optin · Expected browser APIs available$/);
runtime.wp_consent_type = 'optout';
assert.match(inspect(runtime), /modes differ/);
console.log('PASS browser consent diagnostics');

runtime.ccloadConsent.syncError = 'WP Consent API unavailable after 2 seconds.';
runtime.navigator = {cookieEnabled:false};
assert.match(inspect(runtime), /unavailable after 2 seconds.*cookies disabled/);
