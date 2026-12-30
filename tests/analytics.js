'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../assets/js/analytics.js'), 'utf8');
function run(dataset) {
    const scripts = [];
    const window = {};
    const document = {currentScript:{dataset}, createElement:()=>({}), head:{appendChild:s=>scripts.push(s)}};
    const context = {window, document};
    vm.runInNewContext(source, context);
    vm.runInNewContext(source, context);
    return {scripts,window};
}
let x = run({ga:'G-TEST12345',ym:'12345678'});
assert.deepEqual(x.scripts.map(s=>s.src), ['https://www.googletagmanager.com/gtag/js?id=G-TEST12345','https://mc.yandex.ru/metrika/tag.js']);
assert(x.scripts.every(s=>s.async));
assert.equal(x.window.dataLayer[1][1], 'G-TEST12345');
assert.equal(x.window.dataLayer[1][2].allow_google_signals, false);
assert.equal(x.window.ym.a[0][0], 12345678);
assert.equal(x.window.ym.a[0][2].webvisor, false);
assert.equal(run({ga:'G-TEST12345'}).scripts.length,1);
assert.equal(run({ym:'12345678'}).scripts.length,1);
assert.equal(run({ga:'G-"><script>',ym:'123;alert(1)'}).scripts.length,0);
assert.equal(run({}).scripts.length,0);
console.log('PASS: analytics loader, independent providers, no duplication, invalid IDs, no ads or Webvisor');
