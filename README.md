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
