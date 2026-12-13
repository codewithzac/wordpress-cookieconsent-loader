// Exercise the shipped browser loader with a simulated visitor and REST response.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const script = fs.readFileSync(__dirname + '/../cookieconsent-loader/assets/regions.js', 'utf8');

async function check(country, region) {
    let posted;
    const loaded = new Promise(resolve => {
        const visitor = {city: 'Melbourne', country, region, ip: 'private', postal: '3000'};
        const ccloadRegions = {
            paths: {object: 'visitor', country: 'country', region: 'region'},
            endpoint: '/resolve', base: '/assets/', fallback: '/default.js'
        };
        vm.runInNewContext(script, {
            window: {visitor, ccloadRegions}, TextEncoder, AbortController, setTimeout, clearTimeout,
            document: {createElement: () => ({}), head: {appendChild: resolve}},
            fetch: async (url, options) => {
                posted = JSON.parse(options.body);
                return {ok: true, json: async () => ({id: 'a'.repeat(64)})};
            }
        });
    });
    const asset = await loaded;
    assert.deepEqual(posted, {country: country.trim(), region: region.trim()});
    assert.match(asset.src, /cookieconsent\.region\./);
}

(async () => {
    await check('AU', 'Victoria');
    await check('United States', ' New Hampshire ');
    await check('Brazil', 'São Paulo');
    console.log('PASS browser location names and only configured fields sent');
})();
