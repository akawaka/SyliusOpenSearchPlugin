// End-to-end: the controls of the search page (categories, sort, page size, search box, price filter, pagination).
// Env: BASE_URL (default http://127.0.0.1:8080), LOCALE (default en_US), QUERY (default "shirt"), SCREENSHOTS.
import { launchBrowser, reporter } from './devtools.mjs';

const LOCALE = process.env.LOCALE ?? 'en_US';
const QUERY = process.env.QUERY ?? 'shirt';
const B = `${process.env.BASE_URL ?? 'http://127.0.0.1:8080'}/${LOCALE}/search`;
const { check, finish } = reporter();
const b = await launchBrowser({ screenshots: process.env.SCREENSHOTS ?? 'var/e2e', width: 1280, height: 1000 });
// After a click: wait for the new URL, then for the new document to be fully loaded.
const nav = async (condition) => { await b.waitFor(condition); await b.waitFor(`document.readyState === 'complete'`); };
const q = () => b.evaluate('location.search');
const count = () => b.evaluate(`document.querySelectorAll('[data-test-product]').length`);
const total = () => b.evaluate(`Number(document.querySelector('[data-test-search-count]').textContent.match(/\\d+/)[0])`);
try {
  await b.go(`${B}?q=${QUERY}`);
  const all = await total();
  check('count shown', all > 0, String(all));
  await b.go(`${B}?q=${QUERY}`);
  const relevance = await b.evaluate(`[...document.querySelectorAll('[data-test-product-name]')].map(e => e.textContent.trim()).join('|')`);
  await b.go(`${B}?q=${QUERY}&sort=price_asc`);
  const cheapest = await b.evaluate(`[...document.querySelectorAll('[data-test-product-name]')].map(e => e.textContent.trim()).join('|')`);
  check('price sort changes the order', relevance !== cheapest);

  // category link toggles the filter
  await b.evaluate(`[...document.querySelectorAll('[data-test-search-taxon]')].sort((a, b) => Number(a.textContent.match(/\\d+/)[0]) - Number(b.textContent.match(/\\d+/)[0]))[0].click()`); await nav(`location.search.includes('taxon')`);
  const filtered = await total();
  check('category link filters', filtered < all && (await q()).includes('taxon'), `${filtered}/${all} ${await q()}`);
  check('selected category is highlighted', await b.evaluate(`!!document.querySelector('[data-test-search-taxon][aria-current]')`));
  // sort via dropdown link keeps the category and the query
  await b.evaluate(`[...document.querySelectorAll('.dropdown-item')].find(a => new URL(a.href).searchParams.get('sort') === 'price_asc' && !new URL(a.href).searchParams.has('limit')).click()`); await nav(`location.search.includes('sort=price_asc')`);
  check('sort keeps q and category', new RegExp(`q=${QUERY}`).test(await q()) && /taxon/.test(await q()), await q());
  check('sort label shown', (await b.evaluate(`document.body.innerText`)).includes('Sort: cheapest first'));
  // limit
  await b.evaluate(`[...document.querySelectorAll('.dropdown-item')].find(a => new URL(a.href).searchParams.get('limit') === '24').click()`); await nav(`location.search.includes('limit=24')`);
  check('limit keeps sort and category', /sort=price_asc/.test(await q()) && /taxon/.test(await q()), await q());
  check('limit label shown', (await b.evaluate(`document.body.innerText`)).includes('Show: 24'));
  // search box keeps the choices, resets the page
  await b.evaluate(`const i = document.getElementById('akawaka-search-q'); i.value = 'shirt blue'; i.form.querySelector('button[type=submit]').click()`); await nav(`location.search.includes('blue')`);
  check('new search keeps sort, limit and category', /sort=price_asc/.test(await q()) && /limit=24/.test(await q()) && /taxon/.test(await q()) && !/page=/.test(await q()), await q());
  // price form keeps the rest
  await b.go(`${B}?q=${QUERY}&sort=price_desc`);
  await b.evaluate(`const f = document.querySelector('[data-test-search-refinements]'); f.querySelector('[name=price_min]').value = '90'; f.querySelector('button[type=submit]').click()`); await nav(`location.search.includes('price_min')`);
  check('price filter keeps q and sort', new RegExp(`q=${QUERY}`).test(await q()) && /sort=price_desc/.test(await q()) && /price_min=90/.test(await q()), await q());
  check('price filter narrows the results', (await total()) < all, `${await total()}/${all}`);
  // clear button
  await b.evaluate(`document.querySelector('[data-test-clear]').click()`); await nav(`!location.search.includes('price_min')`);
  check('clear button resets filters', !(await q()).includes('sort') && new RegExp(`q=${QUERY}`).test(await q()), await q());
  // invalid limit falls back
  await b.go(`${B}?q=${QUERY}&limit=999`);
  check('unknown limit is ignored', (await count()) === 12, String(await count()));
  // pagination keeps the params
  await b.go(`${B}?q=${QUERY}&sort=price_asc`);
  check('pagination links keep sort', await b.evaluate(`[...document.querySelectorAll('.pagination a')].every(a => a.href.includes('sort=price_asc'))`));
  await b.screenshot('final');
  check('no JavaScript error', b.errors.length === 0, b.errors.join(';'));
} finally { await b.close(); }
process.exit(finish() ? 0 : 1);
