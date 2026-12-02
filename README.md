<p align="center">
    <a href="https://sylius.com" target="_blank">
        <picture>
          <source media="(prefers-color-scheme: dark)" srcset="https://media.sylius.com/sylius-logo-800-dark.png">
          <source media="(prefers-color-scheme: light)" srcset="https://media.sylius.com/sylius-logo-800.png">
          <img alt="Sylius Logo." src="https://media.sylius.com/sylius-logo-800.png">
        </picture>
    </a>
</p>

<h1 align="center">Plugin Skeleton</h1>

<p align="center">Skeleton for starting Sylius plugins.</p>

## Documentation

For a comprehensive guide on Sylius Plugins development please go to Sylius documentation,
there you will find the <a href="https://docs.sylius.com/plugins-development-guide/how-to-create-a-plugin-for-sylius">Plugin Development Guide</a> - it's a great place to start.

For more information about the **Test Application** included in the skeleton, please refer to the [Sylius documentation](https://docs.sylius.com/plugins-development-guide/test-application).

## Quickstart Installation

Run `composer create-project sylius/plugin-skeleton ProjectName`.

### Traditional

1. From the plugin skeleton root directory, run the following commands:

    ```bash
    (cd vendor/sylius/test-application && yarn install)
    (cd vendor/sylius/test-application && yarn build)
    vendor/bin/console assets:install
   
    vendor/bin/console doctrine:database:create
    vendor/bin/console doctrine:migrations:migrate -n
    # Optionally load data fixtures
    vendor/bin/console sylius:fixtures:load -n
    ```

To be able to set up a plugin's database, remember to configure your database credentials in `tests/TestApplication/.env` and `tests/TestApplication/.env.test`.

2. Run your local server:

      ```bash
      symfony server:ca:install
      symfony server:start -d
      ```

3. Open your browser and navigate to `https://localhost:8000`.

### Docker

1. Execute `make init` to initialize the container and install the dependencies.

2. Execute `make database-init` to create the database and run migrations.

3. (Optional) Execute `make load-fixtures` to load the fixtures.

4. Your app is available at `http://localhost`.

## Usage

### Running plugin tests

  - PHPUnit

    ```bash
    vendor/bin/phpunit
    ```

  - Behat (non-JS scenarios)

    ```bash
    vendor/bin/behat --strict --tags="~@javascript&&~@mink:chromedriver"
    ```

  - Behat (JS scenarios)
 
    1. [Install Symfony CLI command](https://symfony.com/download).
 
    2. Start Headless Chrome:
    
      ```bash
      google-chrome-stable --enable-automation --disable-background-networking --no-default-browser-check --no-first-run --disable-popup-blocking --disable-default-apps --allow-insecure-localhost --disable-translate --disable-extensions --no-sandbox --enable-features=Metal --headless --remote-debugging-port=9222 --window-size=2880,1800 --proxy-server='direct://' --proxy-bypass-list='*' http://127.0.0.1
      ```
    
    3. Install SSL certificates (only once needed) and run test application's webserver on `127.0.0.1:8080`:
    
      ```bash
      symfony server:ca:install
      APP_ENV=test symfony server:start --port=8080 --daemon
      ```
    
    4. Run Behat:
    
      ```bash
      vendor/bin/behat --strict --tags="@javascript,@mink:chromedriver"
      ```
    
  - Static Analysis
      
    - PHPStan
    
      ```bash
      vendor/bin/phpstan analyse -c phpstan.neon -l max src/  
      ```

  - Coding Standard
  
    ```bash
    vendor/bin/ecs check
    ```

### Opening Sylius with your plugin

- Using `test` environment:

    ```bash
    APP_ENV=test vendor/bin/console sylius:fixtures:load -n
    APP_ENV=test symfony server:start -d
    ```
    
- Using `dev` environment:

    ```bash
    vendor/bin/console sylius:fixtures:load -n
    symfony server:start -d
    ```

## OpenSearch indexing

Start OpenSearch (and Dashboards on http://localhost:5601) for development:

```bash
docker compose up -d opensearch
export OPENSEARCH_URL=http://localhost:9200
```

Rebuild the product indices — one per channel and locale, exposed through the alias
`{index_prefix}_{channel}_{locale}` (e.g. `sylius_product_fashion_web_en_us`):

```bash
bin/console akawaka:opensearch:reindex                       # everything
bin/console akawaka:opensearch:reindex --channel=FASHION_WEB --locale=en_US
```

A new timestamped index is filled next to the live one, then the alias is switched
atomically and the previous index is removed: searches are never interrupted, and a
failure leaves the live index untouched.

Analyzers are provided for English and French (stemming, stop words, elision, accent
folding); other locales use a plain lowercase/ascii-folding chain.

Integration tests run against a real OpenSearch (`OPENSEARCH_URL`, default
`http://localhost:9200`) and are skipped when it is unreachable.

## Search page

`GET /{_locale}/search` lists the matching products. Import the route with the same
prefix as the other shop routes:

```yaml
# config/routes/akawaka_sylius_open_search.yaml
akawaka_sylius_open_search_shop:
    resource: "@AKAWAKASyliusOpenSearchPlugin/config/routes/shop.yaml"
    prefix: /{_locale}
    requirements:
        _locale: ^[A-Za-z]{2,4}(_([A-Za-z]{4}|[0-9]{3}))?(_([A-Za-z]{2}|[0-9]{3}))?$
```

| Query parameter | Meaning |
|---|---|
| `q` | Search text. Typos are tolerated and partially typed words match. Every word must match. |
| `sort` | `relevance` (default), `newest`, `name_asc`, `name_desc`, `price_asc`, `price_desc` |
| `taxon[]` | Taxon codes (a product matches if it belongs to any of them) |
| `price_min`, `price_max` | In the channel currency; a product matches if one of its variants is in range |
| `in_stock` | `1` to hide out-of-stock products |
| `page` | Page number |

OpenSearch finds and ranks the products; the entities are then loaded from the database,
so product cards, prices and promotions are rendered by Sylius exactly as in the catalog.
Products disabled since the last indexation are dropped silently. If OpenSearch is down the
page answers `503` with a friendly message.

Tuning (fields and boosts, fuzziness, page size) is done under `akawaka_sylius_open_search.search`.
Override `@AKAWAKASyliusOpenSearchPlugin/shop/search/index.html.twig` to change the markup.

## Autocomplete

A search box with autocomplete is added to the shop header (Twig hook
`sylius_shop.base.header.content`, priority 250). While typing it suggests completed search
terms and the best matching products (image and price rendered by Sylius), tolerates typos
and ignores accents. It is an ARIA combobox: arrow keys, `Enter`, `Escape`, screen reader
announcements, and the form still works without JavaScript.

`GET /{_locale}/search/suggest?q=…` returns the list items as an HTML fragment
(`204` when there is nothing to suggest, `503` when OpenSearch is down). Override
`@AKAWAKASyliusOpenSearchPlugin/shop/search/suggest.html.twig` to change the markup.

Options, under `akawaka_sylius_open_search.autocomplete`: `min_length`, `product_suggestions`,
`term_suggestions`.

### Frontend assets

The plugin ships a Stimulus controller and a stylesheet in `assets/shop/entrypoint.js`.
It starts its own Stimulus application, so it does not depend on how the shop registers its
controllers. Include the entrypoint in your shop bundle (the Sylius test application already
does), which needs `@hotwired/stimulus`:

```js
import '../../vendor/akawaka/sylius-open-search-plugin/assets/shop/entrypoint';
```

To hide the header box, disable the hook:

```yaml
sylius_twig_hooks:
    hooks:
        'sylius_shop.base.header.content':
            akawaka_search:
                enabled: false
```

### Browser test

```bash
BASE_URL=http://127.0.0.1:8080 node tests/E2E/autocomplete.mjs
```

Drives a headless Chromium through the DevTools protocol (typing, debounce, keyboard, mouse,
ARIA attributes, navigation, mobile layout, JavaScript errors) and saves screenshots.

## Synonyms

Synonyms are managed in the Sylius administration, under **Search → Synonyms**.

| Kind | Terms | Also search for | Effect |
|---|---|---|---|
| Interchangeable | `sweater, pullover, jumper` | *(empty)* | each word finds the products of the others |
| One-way | `tee` | `t-shirt` | searching `tee` also finds t-shirts, not the reverse |

* A synonym can be limited to one channel and/or one locale (empty = all).
* Multi-word terms are supported (`hoodie` → `hooded sweatshirt`).
* Synonyms are applied **at search time only**: the index analyzer is untouched, so changing a synonym never requires reindexing the products.
* Saving, disabling or deleting a synonym updates the live indices immediately. If OpenSearch is unreachable the change is saved and logged; apply it later with:

```bash
bin/console akawaka:opensearch:synonyms:sync            # only the outdated indices
bin/console akawaka:opensearch:synonyms:sync --force    # all of them
bin/console akawaka:opensearch:synonyms:sync --channel=WEB --locale=fr_FR
```

* A full `akawaka:opensearch:reindex` builds the new index with the current synonyms.

**Known limit**: OpenSearch only reloads synonyms by closing the index briefly (about 0.5 s). Searches made through the plugin retry transparently during that window (measured: 0 failed searches on 20 000 documents), but other clients querying the alias directly may get an `index_closed_exception`.

### Administration setup

Import the admin routes with the admin prefix:

```yaml
akawaka_sylius_open_search_admin:
    resource: "@AKAWAKASyliusOpenSearchPlugin/config/routes/admin.yaml"
    prefix: '/%sylius_admin.path_name%'
```

Then run `bin/console doctrine:migrations:migrate`.

## Incremental indexing

Once an index exists (`akawaka:opensearch:reindex`), it follows the catalog on its own: a Doctrine listener notices the changes of products, translations, variants, prices, stock, attributes, images, product taxons and taxons, then asks for the matching documents to be updated. One message is sent per flush, whatever the number of entities that changed.

| Change | Effect on the index |
|---|---|
| product created / modified | document indexed or updated |
| product disabled, removed from a channel, or deleted | document removed |
| price, stock, option, attribute, image | document updated |
| taxon renamed or deleted | documents of its products (and of its sub-taxons) updated |

```yaml
# config/packages/akawaka_sylius_open_search.yaml
akawaka_sylius_open_search:
    indexing:
        incremental:
            enabled: true      # false: no listener, only akawaka:opensearch:reindex updates the indices
            transport: ~       # e.g. "main": updates are handled by a Messenger worker
    synonyms:
        sync_on_change: true   # false: no listener, use akawaka:opensearch:synonyms:sync
```

* **Without `transport`** the update is made right after the flush, in the same request. If OpenSearch is unreachable, the error is logged and the catalog change is still saved.
* **With `transport`** the messages (`SyncProducts`, `SyncTaxonProducts`) are routed to that Messenger transport; start a worker with `bin/console messenger:consume main`. Failed messages follow the retry and failure strategy of the transport.
* The messages travel on a dedicated bus, `akawaka_sylius_open_search.bus`.
* Messages already queued are still handled when the listener is disabled.

**Known limits**
* Nothing is updated when an index does not exist yet, or while it is being rebuilt by a full reindex: run `akawaka:opensearch:reindex` again after a long outage or a bulk import made with raw SQL.
* Catalog promotions applied by Sylius' own workers update prices through Doctrine, so they are followed too, but each batch generates its own messages: prefer an asynchronous `transport` on busy shops.
* With a transport that is not on the database connection (AMQP, Redis...), a very fast worker may read a product before the transaction that changed it is committed.
