import { spawn } from 'node:child_process';
import { writeFileSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

// End-to-end test of the storefront autocomplete in a real (headless) Chromium.
//
//   BASE_URL=http://127.0.0.1:8080 node tests/E2E/autocomplete.mjs [screenshots-dir]
//
// Needs a shop with the plugin assets built, OpenSearch running and products indexed
// (bin/console akawaka:opensearch:reindex). Optional: CHROMIUM_BIN, DEVTOOLS_PORT.
// Uses only Node (>= 22) built-ins: no npm dependency.
import { mkdirSync } from 'node:fs';
const OUT = process.argv[2] ?? 'var/e2e';
mkdirSync(OUT, { recursive: true });
const BASE = (process.env.BASE_URL ?? 'http://127.0.0.1:8080').replace(/\/$/, '');
const DEVTOOLS_PORT = process.env.DEVTOOLS_PORT ?? '9333';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

const profile = mkdtempSync(join(tmpdir(), 'akawaka-chromium-'));
const chrome = spawn(process.env.CHROMIUM_BIN ?? 'chromium', [
    '--headless=new', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${DEVTOOLS_PORT}`,
    `--user-data-dir=${profile}`, '--window-size=1280,900', 'about:blank',
], { stdio: 'ignore' });

let ws; let id = 0; const pending = new Map(); const consoleErrors = []; const events = [];
const results = []; let failed = 0;
const check = (name, ok, detail = '') => { results.push(`${ok ? 'PASS' : 'FAIL'}  ${name}${ok ? '' : '  -> ' + detail}`); if (!ok) failed++; };
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const msgId = ++id; pending.set(msgId, { resolve, reject });
    ws.send(JSON.stringify({ id: msgId, method, params }));
});
const evaluate = async (expression) => {
    const r = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 300));
    return r.result.value;
};
const waitFor = async (expression, timeout = 5000) => {
    const end = Date.now() + timeout;
    while (Date.now() < end) { if (await evaluate(expression)) return true; await sleep(100); }
    return false;
};
const key = async (k, code = k, vk = 0) => {
    // A real Enter carries a carriage return, which is what triggers the implicit form submission.
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: k, code, windowsVirtualKeyCode: vk, ...(k === 'Enter' ? { text: '\r' } : {}) });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: k, code, windowsVirtualKeyCode: vk });
};
const type = async (text) => { for (const ch of text) { await send('Input.dispatchKeyEvent', { type: 'keyDown', text: ch, key: ch }); await send('Input.dispatchKeyEvent', { type: 'keyUp', key: ch }); await sleep(30); } };
const state = () => evaluate(`(() => { const i=document.querySelector('#akawaka-search-input'), l=document.querySelector('#akawaka-search-listbox'); const o=[...l.querySelectorAll('[role=option]')]; return JSON.stringify({expanded:i.getAttribute('aria-expanded'), hidden:l.hidden, options:o.length, selected:o.findIndex(x=>x.getAttribute('aria-selected')==='true'), active:i.getAttribute('aria-activedescendant'), activeId:o.find(x=>x.getAttribute('aria-selected')==='true')?.id ?? null, status:document.querySelector('[data-akawaka-search-autocomplete-target=status]').textContent, value:i.value, selStart:i.selectionStart, selEnd:i.selectionEnd, focused:document.activeElement===i}); })()`).then(JSON.parse);
const shot = async (name) => { const r = await send('Page.captureScreenshot', { format: 'png' }); writeFileSync(`${OUT}/${name}.png`, Buffer.from(r.data, 'base64')); };

try {
    let target; for (let i = 0; i < 50 && !target; i++) { try { target = (await (await fetch(`http://127.0.0.1:${DEVTOOLS_PORT}/json/list`)).json()).find((t) => t.type === 'page'); } catch {} if (!target) await sleep(200); }
    if (!target) throw new Error('Chromium did not start');
    ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((r) => (ws.onopen = r));
    ws.onmessage = (m) => { const d = JSON.parse(m.data); if (d.id && pending.has(d.id)) { const p = pending.get(d.id); pending.delete(d.id); d.error ? p.reject(new Error(d.error.message)) : p.resolve(d.result); } else if (d.method) { events.push(d); if (d.method === 'Runtime.exceptionThrown') consoleErrors.push(JSON.stringify(d.params.exceptionDetails).slice(0, 200)); if (d.method === 'Runtime.consoleAPICalled' && d.params.type === 'error') consoleErrors.push(JSON.stringify(d.params.args.map((a) => a.value ?? a.description)).slice(0, 200)); } };
    await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable');
    await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 900, deviceScaleFactor: 1, mobile: false });

    const go = async (url) => { await send('Page.navigate', { url }); await waitFor(`document.readyState==='complete'`, 15000); await sleep(500); };

    await go(`${BASE}/en_US/`);
    check('search box is in the header', await evaluate(`!!document.querySelector('#akawaka-search-input')`));
    check('stimulus controller connected', await waitFor(`document.querySelector('form[data-controller~=akawaka-search-autocomplete]') !== null && window.getComputedStyle(document.querySelector('#akawaka-search-listbox')).display === 'none'`));
    let s = await state();
    check('initially collapsed', s.expanded === 'false' && s.hidden === true, JSON.stringify(s));

    // Below the minimum length: no request.
    await evaluate(`document.querySelector('#akawaka-search-input').focus()`);
    await type('j'); await sleep(600);
    s = await state(); check('1 char: nothing opens', s.hidden === true, JSON.stringify(s));
    const reqs1 = events.filter((e) => e.method === 'Network.requestWillBeSent' && e.params.request.url.includes('/search/suggest')).length;
    check('1 char: no request sent', reqs1 === 0, `requests=${reqs1}`);

    // Debounce: typing "jea" quickly sends a single request.
    await type('ea');
    check('suggestions open', await waitFor(`document.querySelector('#akawaka-search-listbox').hidden === false`), 'listbox still hidden');
    await sleep(300);
    const reqs2 = events.filter((e) => e.method === 'Network.requestWillBeSent' && e.params.request.url.includes('/search/suggest')).length;
    check('debounced to a single request', reqs2 === 1, `requests=${reqs2}`);
    s = await state();
    check('combobox is expanded', s.expanded === 'true', JSON.stringify(s));
    check('7 options (1 term + 5 products + see all)', s.options === 7, JSON.stringify(s));
    check('nothing selected yet', s.selected === -1 && s.active === null, JSON.stringify(s));
    check('screen reader status announced', /7 suggestions available/.test(s.status), s.status);
    check('input is completed in place, completion selected', s.value.length > 3 && s.value.toLowerCase().startsWith('jea') && s.selStart === 3 && s.selEnd === s.value.length, JSON.stringify(s));
    check('product thumbnails actually load', await waitFor(`(() => { const imgs=[...document.querySelectorAll('#akawaka-search-listbox img')]; return imgs.length === 5 && imgs.every(i => i.complete && i.naturalWidth > 0); })()`, 15000), await evaluate(`JSON.stringify([...document.querySelectorAll('#akawaka-search-listbox img')].map(i => [i.complete, i.naturalWidth]))`));
    await shot('1-suggestions-open');

    // Keyboard navigation.
    await key('ArrowDown', 'ArrowDown', 40);
    s = await state(); check('ArrowDown selects the first option', s.selected === 0 && s.active === s.activeId && s.focused, JSON.stringify(s));
    await key('ArrowDown', 'ArrowDown', 40); await key('ArrowDown', 'ArrowDown', 40);
    s = await state(); check('ArrowDown x3 -> third option', s.selected === 2, JSON.stringify(s));
    await key('ArrowUp', 'ArrowUp', 38); await key('ArrowUp', 'ArrowUp', 38); await key('ArrowUp', 'ArrowUp', 38);
    s = await state(); check('ArrowUp wraps to the last option', s.selected === 6, JSON.stringify(s));
    await key('ArrowDown', 'ArrowDown', 40);
    s = await state(); check('ArrowDown wraps to the first option', s.selected === 0, JSON.stringify(s));
    check('focus stays in the input', s.focused);
    await key('ArrowDown', 'ArrowDown', 40); await key('ArrowDown', 'ArrowDown', 40);
    await shot('2-keyboard-selection');

    // Escape: first drops the inline completion, then closes the list, then clears the field.
    await key('Escape', 'Escape', 27);
    s = await state(); check('first Escape drops the completion only', s.value === 'jea' && s.hidden === false, JSON.stringify(s));
    await key('Escape', 'Escape', 27);
    s = await state(); check('second Escape closes the list', s.hidden === true && s.expanded === 'false' && s.active === null && s.value === 'jea', JSON.stringify(s));
    await key('Escape', 'Escape', 27);
    s = await state(); check('third Escape clears the field', s.value === '', JSON.stringify(s));

    // Backspace removes the completion and it is not proposed again.
    await type('jea');
    await waitFor(`(() => { const i = document.querySelector('#akawaka-search-input'); return i.value.length > 3 && i.selectionEnd > i.selectionStart; })()`);
    await key('Backspace', 'Backspace', 8);
    await sleep(800);
    s = await state(); check('Backspace keeps what was typed, no new completion', s.value === 'jea', JSON.stringify(s));

    // Disabled (autocomplete.inline_completion: false): the list works, the input is left alone.
    await evaluate(`(() => { document.querySelector('form[data-controller~=akawaka-search-autocomplete]').setAttribute('data-akawaka-search-autocomplete-inline-completion-value', 'false'); const i = document.querySelector('#akawaka-search-input'); i.value = ''; i.focus(); })()`);
    await type('jea');
    await waitFor(`document.querySelector('#akawaka-search-listbox').hidden === false`);
    await sleep(300);
    s = await state(); check('inline completion disabled: input untouched', s.value === 'jea' && s.hidden === false, JSON.stringify(s));
    await evaluate(`(() => { document.querySelector('form[data-controller~=akawaka-search-autocomplete]').setAttribute('data-akawaka-search-autocomplete-inline-completion-value', 'true'); const i = document.querySelector('#akawaka-search-input'); i.value = ''; i.focus(); })()`);

    // Enter on a selected product navigates to it.
    await type('jea');
    await waitFor(`document.querySelector('#akawaka-search-listbox').hidden === false`);
    await key('ArrowDown', 'ArrowDown', 40); await key('ArrowDown', 'ArrowDown', 40);
    const expectedUrl = await evaluate(`document.querySelectorAll('#akawaka-search-listbox [role=option]')[1].dataset.url`);
    await key('Enter', 'Enter', 13);
    await waitFor(`location.pathname === ${JSON.stringify(expectedUrl)}`, 8000);
    check('Enter opens the selected product', await evaluate(`location.pathname`) === expectedUrl, `at ${await evaluate('location.pathname')} expected ${expectedUrl}`);

    // Enter without selection submits the form to the search page.
    await go(`${BASE}/en_US/`);
    await evaluate(`document.querySelector('#akawaka-search-input').focus()`);
    await type('shrit');
    await waitFor(`document.querySelector('#akawaka-search-listbox').hidden === false`);
    await key('Enter', 'Enter', 13);
    await waitFor(`location.pathname === '/en_US/search'`, 8000);
    check('Enter without selection submits the search', (await evaluate(`location.pathname + location.search`)) === '/en_US/search?q=shrit', await evaluate('location.href'));
    check('search page keeps the query in the header box', (await evaluate(`document.querySelector('#akawaka-search-input').value`)) === 'shrit');
    await shot('3-search-page');

    // Mouse: hover highlights, click navigates; click outside closes.
    await go(`${BASE}/en_US/`);
    await evaluate(`document.querySelector('#akawaka-search-input').focus()`);
    await type('jea');
    await waitFor(`document.querySelector('#akawaka-search-listbox').hidden === false`);
    const box = JSON.parse(await evaluate(`(() => { const r = document.querySelectorAll('#akawaka-search-listbox [role=option]')[3].getBoundingClientRect(); return JSON.stringify({x: r.x + r.width/2, y: r.y + r.height/2}); })()`));
    await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: box.x, y: box.y });
    s = await state(); check('hover highlights the option', s.selected === 3, JSON.stringify(s));
    const clickUrl = await evaluate(`document.querySelectorAll('#akawaka-search-listbox [role=option]')[3].dataset.url`);
    await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: box.x, y: box.y, button: 'left', clickCount: 1 });
    await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: box.x, y: box.y, button: 'left', clickCount: 1 });
    await waitFor(`location.pathname === ${JSON.stringify(clickUrl)}`, 8000);
    check('click opens the option', (await evaluate('location.pathname')) === clickUrl, await evaluate('location.pathname'));

    await go(`${BASE}/en_US/`);
    await evaluate(`document.querySelector('#akawaka-search-input').focus()`);
    await type('jea'); await waitFor(`document.querySelector('#akawaka-search-listbox').hidden === false`);
    await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: 20, y: 600, button: 'left', clickCount: 1 });
    await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: 20, y: 600, button: 'left', clickCount: 1 });
    s = await state(); check('click outside closes the list', s.hidden === true, JSON.stringify(s));
    await evaluate(`document.querySelector('#akawaka-search-input').focus()`);
    s = await state(); check('refocus reopens the previous suggestions', s.hidden === false, JSON.stringify(s));

    // No result: stays closed.
    await evaluate(`(() => { const i = document.querySelector('#akawaka-search-input'); i.value=''; i.dispatchEvent(new Event('input',{bubbles:true})); })()`);
    await type('zzzzqq'); await sleep(900);
    s = await state(); check('no suggestion: list closed', s.hidden === true && s.expanded === 'false', JSON.stringify(s));

    // Search unavailable: server 503 => closed, no JS error.
    await evaluate(`(() => { const f = document.querySelector('form[data-controller~=akawaka-search-autocomplete]'); f.setAttribute('data-akawaka-search-autocomplete-url-value', '/en_US/search/does-not-exist'); })()`);
    await evaluate(`(() => { const i = document.querySelector('#akawaka-search-input'); i.value=''; i.focus(); })()`);
    await type('jea'); await sleep(900);
    s = await state(); check('server error: list closed', s.hidden === true, JSON.stringify(s));

    // Responsive layout.
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 2, mobile: true });
    await go(`${BASE}/en_US/`);
    await evaluate(`document.querySelector('#akawaka-search-input').focus()`);
    await type('jea'); await waitFor(`document.querySelector('#akawaka-search-listbox').hidden === false`);
    await sleep(400);
    check('mobile: no horizontal scroll', await evaluate(`document.documentElement.scrollWidth <= window.innerWidth`), await evaluate('document.documentElement.scrollWidth + ">" + window.innerWidth'));
    await shot('4-mobile');

    check('no JavaScript errors', consoleErrors.length === 0, consoleErrors.join(' | '));
} catch (e) {
    check('script ran to completion', false, e.stack || String(e));
} finally {
    console.log(results.join('\n'));
    console.log(`\n${results.length - failed}/${results.length} passed`);
    try { ws?.close(); } catch {}
    chrome.kill('SIGKILL');
    process.exit(failed ? 1 : 0);
}
