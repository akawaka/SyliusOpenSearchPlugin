# Tutorial: index and search a custom field

By default the plugin indexes the name, SKUs, descriptions, taxons, attributes, options, prices, stock and image of the products. This tutorial adds your own field — a **brand** — to the index and makes the search page look into it.

## How it works

The documents sent to OpenSearch are built by a **chain of contributors**. Each contributor is a PHP class that owns some fields: it declares their **mapping** and fills their **value**. The chain runs the contributors one after the other, each one receiving the document built by the previous ones.

```
DocumentContext ──► IdentityContributor ──► NameContributor ──► … ──► YourContributor ──► document
                    (id, code, slug…)       (name, suggest)           (brand)
```

The plugin's own fields use the same mechanism (`src/Document/Contributor/`), so they are good examples.

The index uses `dynamic: strict`: OpenSearch refuses a field that no contributor declared, so a field is never indexed by accident.

## 1. Write the contributor

Create a class implementing `DocumentFieldContributorInterface` and tag it with the `#[AsDocumentFieldContributor]` attribute. With the default `autoconfigure: true` of Symfony, nothing else is needed.

```php
<?php

declare(strict_types=1);

namespace App\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\DocumentFieldContributorInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;
use AKAWAKA\SyliusOpenSearchPlugin\Index\Mapping;

#[AsDocumentFieldContributor(searchBoost: ['brand' => 3.0])]
final class BrandContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return ['brand' => Mapping::text()];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        $brand = $context->product->getBrand(); // your own entity or attribute

        return [...$document, 'brand' => $brand?->getName()];
    }
}
```

* `getMapping()` returns `field name => OpenSearch mapping`. `Mapping::text()` is a full-text field analysed for the locale of the index (stemming, accents, synonyms). Use `['type' => 'keyword']` for an exact value, `Mapping::normalizedKeyword()` for an exact value without case or accents, or any other [OpenSearch field type](https://opensearch.org/docs/latest/field-types/).
* `contribute()` receives the `DocumentContext` and the document built so far, and returns it with the new fields. Always spread `...$document` so the previous fields are kept.
* `searchBoost` adds the field to the search, with its boost (see step 3).

### What the context gives you

| Property | Content |
|---|---|
| `$context->product` | the Sylius product |
| `$context->channel` | the channel of the index |
| `$context->localeCode` | the locale of the index (one index per channel and locale) |
| `$context->translation` | the translation of the product in that locale |
| `$context->variants` | the enabled variants |

### Order of the chain

`#[AsDocumentFieldContributor(priority: 10)]`: contributors with a higher priority run first (default `0`). It only matters when a contributor reads a field written by another one.

A field must have **one owner**: if two contributors declare the same field, building the index fails with a `DuplicatedFieldException` naming the class.

## 2. Rebuild the indices

The mapping changed, so the indices have to be rebuilt:

```bash
bin/console akawaka:opensearch:reindex
```

Check the result in the mapping of an index:

```bash
curl -s localhost:9200/sylius_product_fashion_web_en_us/_mapping | jq '.. | .brand? // empty'
```

Once the index exists, the incremental indexing keeps the new field up to date like the others, through the same chain.

## 3. Search in the field

The `searchBoost` of the attribute adds `brand^3.0` to the fields searched by the search page and the autocomplete products. To change it without touching the code, use the configuration, which has the last word:

```yaml
akawaka_sylius_open_search:
    search:
        fields:
            brand: 5.0          # overrides the boost of the attribute
            description: 0      # 0 removes a field from the search
```

The built-in boosts are `name` 5, `sku` 4, `short_description` 2 and `description` 1.

A field that must only be indexed (to filter or sort on it later) does not need a `searchBoost`.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `strict_dynamic_mapping_exception` while indexing | A document contains a field no contributor declared in `getMapping()`. |
| `DuplicatedFieldException` | Two contributors declare the same field. |
| The contributor is ignored | The class is not a service, or `autoconfigure` is disabled: add the tag `akawaka_sylius_open_search.document_contributor` yourself. |
| The field is empty in the search | The indices were not rebuilt: run `akawaka:opensearch:reindex`. |
| The field is indexed but does not influence the search | It has no boost: add `searchBoost` or `search.fields`, and use a `text` mapping (a `keyword` only matches the exact value). |
