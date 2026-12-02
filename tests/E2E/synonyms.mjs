// End-to-end: manage a synonym in the Sylius admin and check the shop search follows.
// Env: BASE_URL (default http://127.0.0.1:8080), ADMIN_USER / ADMIN_PASSWORD (test app fixtures), LOCALE (default en_US),
//      TERM_FROM / TERM_TO: two words, the shop has products for TERM_TO only.
import { launchBrowser, reporter, sleep } from './devtools.mjs';

const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8080';
const LOCALE = process.env.LOCALE ?? 'en_US';
const FROM = process.env.TERM_FROM ?? 'trousers';
const TO = process.env.TERM_TO ?? 'jeans';
const { check, finish } = reporter();
const browser = await launchBrowser({ screenshots: process.env.SCREENSHOTS ?? 'var/e2e' });
const count = async (q) => {
    await browser.go(`${BASE}/${LOCALE}/search?q=${encodeURIComponent(q)}`);
    return browser.evaluate(`document.querySelectorAll('[data-test-product], .product-card, [data-test-search-result]').length`);
};
const field = (name, value) => browser.evaluate(`(() => { const e = document.querySelector('[name="akawaka_sylius_open_search_search_synonym[${name}]"]'); e.value = ${JSON.stringify(value)}; e.dispatchEvent(new Event('input', {bubbles: true})); e.dispatchEvent(new Event('change', {bubbles: true})); })()`);
const submit = async () => { await browser.evaluate(`document.querySelector('button[type=submit][form="akawaka_sylius_open_search_search_synonym"]').click()`); await sleep(1500); };

try {
    await browser.go(`${BASE}/admin/login`);
    await browser.evaluate(`(() => { document.querySelector('input[name=_username]').value = ${JSON.stringify(process.env.ADMIN_USER ?? 'sylius')}; document.querySelector('input[name=_password]').value = ${JSON.stringify(process.env.ADMIN_PASSWORD ?? 'sylius')}; document.querySelector('form button[type=submit]').click(); })()`);
    check('admin login', await browser.waitFor(`location.pathname === '/admin/'`, 15000));

    const before = await count(FROM);
    const reference = await count(TO);
    check(`baseline: "${FROM}" finds nothing, "${TO}" finds products`, before === 0 && reference > 0, `${before} / ${reference}`);

    // Create
    await browser.go(`${BASE}/admin/search-synonyms/new`);
    check('create form is displayed', await browser.evaluate(`!!document.querySelector('[name="akawaka_sylius_open_search_search_synonym[terms]"]')`));
    await browser.evaluate(`document.querySelector('[name="akawaka_sylius_open_search_search_synonym[enabled]"]').checked = true`);
    await submit();
    check('empty form is rejected with an error', await browser.evaluate(`location.pathname.endsWith('/new') && document.body.innerText.length > 0 && !!document.querySelector('.invalid-feedback, .is-invalid, .alert-danger')`));
    await field('terms', `${FROM}, ${TO}`);
    await browser.evaluate(`document.querySelector('[name="akawaka_sylius_open_search_search_synonym[enabled]"]').checked = true`);
    await submit();
    check('synonym saved, back on the list', await browser.waitFor(`location.pathname === '/admin/search-synonyms/' && document.body.innerText.includes(${JSON.stringify(FROM)})`, 8000));
    await browser.screenshot('synonyms-list');
    check('shop search follows the new synonym', (await count(FROM)) === reference, `${await count(FROM)} vs ${reference}`);

    // Invalid term
    await browser.go(`${BASE}/admin/search-synonyms/new`);
    await field('terms', 'a => b, c');
    await submit();
    check('invalid term is refused', await browser.evaluate(`location.pathname.endsWith('/new') && document.body.innerText.includes('not a valid term')`));

    // Disable
    await browser.go(`${BASE}/admin/search-synonyms/`);
    const editUrl = await browser.evaluate(`[...document.querySelectorAll('a[href$="/search-synonyms/1/edit"], a[href^="/admin/search-synonyms/"][href$="/edit"]')][0].getAttribute('href')`);
    await browser.go(`${BASE}${editUrl}`);
    check('edit form is displayed with the saved terms', await browser.evaluate(`document.querySelector('[name="akawaka_sylius_open_search_search_synonym[terms]"]')?.value === ${JSON.stringify(`${FROM}, ${TO}`)}`), `url ${editUrl}, title ${await browser.evaluate('document.title')}`);
    await browser.evaluate(`document.querySelector('[name="akawaka_sylius_open_search_search_synonym[enabled]"]').checked = false`);
    await submit();
    check('disabling the synonym removes its effect', (await count(FROM)) === 0);

    // Delete
    await browser.go(`${BASE}/admin/search-synonyms/`);
    await browser.evaluate(`document.querySelector('tbody [data-bs-target^="#delete-modal-"]').click()`);
    await browser.waitFor(`!!document.querySelector('.modal.show')`);
    await sleep(400);
    await browser.evaluate(`document.querySelector('.modal.show button[type=submit]').click()`);
    await sleep(1500);
    await browser.go(`${BASE}/admin/search-synonyms/`);
    check('deleted synonym is gone from the list', await browser.evaluate(`!document.body.innerText.includes(${JSON.stringify(FROM)})`));

    check('no JavaScript error', browser.errors.length === 0, browser.errors.join('; '));
} finally {
    await browser.close();
}
process.exit(finish() ? 0 : 1);
