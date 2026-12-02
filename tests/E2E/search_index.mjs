// End-to-end: the "Search index" admin page. PHASE=1 (default) or PHASE=2 (after a synonym was inserted behind the plugin's back).
// Env: BASE_URL, OPENSEARCH_URL (default http://localhost:9200), ADMIN_USER / ADMIN_PASSWORD, ALIAS.
import { launchBrowser, reporter, sleep } from './devtools.mjs';

const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8080';
const SEARCH = process.env.OPENSEARCH_URL ?? 'http://localhost:9200';
const ALIAS = process.env.ALIAS ?? 'sylius_product_fashion_web_en_us';
const PHASE = process.env.PHASE ?? '1';
const { check, finish } = reporter();
const browser = await launchBrowser({ screenshots: process.env.SCREENSHOTS ?? 'var/e2e' });
const row = (alias) => `document.querySelector('[data-test-index="${alias}"]')`;
const cell = (selector) => browser.evaluate(`${row(ALIAS)}?.querySelector('${selector}')?.textContent.trim() ?? null`);
const click = async (selector) => { await browser.evaluate(`document.querySelector('${selector}').click()`); await sleep(2500); };
const flash = () => browser.evaluate(`[...document.querySelectorAll('.alert')].map((a) => a.textContent.trim()).join(' | ')`);

try {
    await browser.go(`${BASE}/admin/login`);
    await browser.evaluate(`(() => { document.querySelector('input[name=_username]').value = ${JSON.stringify(process.env.ADMIN_USER ?? 'sylius')}; document.querySelector('input[name=_password]').value = ${JSON.stringify(process.env.ADMIN_PASSWORD ?? 'sylius')}; document.querySelector('form button[type=submit]').click(); })()`);
    check('admin login', await browser.waitFor(`location.pathname === '/admin/'`, 15000));
    check('menu entry', await browser.evaluate(`!!document.querySelector('a[href="/admin/search-index"]')`));

    await browser.go(`${BASE}/admin/search-index`);
    await browser.screenshot(`index-phase-${PHASE}`);

    if ('1' === PHASE) {
        check('page is displayed', await browser.evaluate(`!!document.querySelector('[data-test-index-status]')`), await browser.evaluate('document.title'));
        check('index is ready', 'ready' === await browser.evaluate(`${row(ALIAS)}?.querySelector('[data-test-state]')?.dataset.testState`));
        const documents = Number((await cell('[data-test-documents]'))?.replace(/\s/g, ''));
        check('document count is shown', documents > 0, String(documents));
        check('synonyms are up to date', 'up_to_date' === await browser.evaluate(`${row(ALIAS)}?.querySelector('[data-test-synonyms]')?.dataset.testSynonyms`));

        await click('[data-test-reindex-all]');
        check('full reindexation succeeds', (await flash()).includes('rebuilt'), await flash());
        check('index is still ready with its documents', Number((await cell('[data-test-documents]'))?.replace(/\s/g, '')) === documents);

        // The index disappears: the page tells, and one click rebuilds it.
        await fetch(`${SEARCH}/${ALIAS}`, { method: 'DELETE' }).catch(() => {});
        const real = await (await fetch(`${SEARCH}/_cat/indices/${ALIAS}_*?format=json`)).json();
        for (const index of real) await fetch(`${SEARCH}/${index.index}`, { method: 'DELETE' });
        await browser.go(`${BASE}/admin/search-index`);
        check('missing index is reported', 'missing' === await browser.evaluate(`${row(ALIAS)}?.querySelector('[data-test-state]')?.dataset.testState`));
        await click(`[data-test-index="${ALIAS}"] [data-test-reindex]`);
        check('single index reindexation recreates it', 'ready' === await browser.evaluate(`${row(ALIAS)}?.querySelector('[data-test-state]')?.dataset.testState`), await flash());
        check('documents are back', Number((await cell('[data-test-documents]'))?.replace(/\s/g, '')) === documents);

        // CSRF
        const status = await browser.evaluate(`fetch('/admin/search-index/reindex', {method: 'POST', body: new URLSearchParams({_csrf_token: 'forged'}), redirect: 'manual'}).then(r => r.type + ':' + r.status)`);
        check('forged token is refused', await browser.evaluate(`fetch('/admin/search-index/reindex', {method: 'POST', body: new URLSearchParams({_csrf_token: 'forged'})}).then(r => r.text()).then(t => t.includes('security token is invalid'))`), status);
    } else {
        check('outdated synonyms are reported', 'outdated' === await browser.evaluate(`${row(ALIAS)}?.querySelector('[data-test-synonyms]')?.dataset.testSynonyms`));
        await click('[data-test-sync-synonyms]');
        check('apply synonyms succeeds', (await flash()).includes('synonyms have been applied'), await flash());
        check('synonyms are up to date again', 'up_to_date' === await browser.evaluate(`${row(ALIAS)}?.querySelector('[data-test-synonyms]')?.dataset.testSynonyms`));
    }
    check('no JavaScript error', browser.errors.length === 0, browser.errors.join('; '));
} finally {
    await browser.close();
}
process.exit(finish() ? 0 : 1);
