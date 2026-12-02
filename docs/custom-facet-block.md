# Tutorial: add a type of facet block

The blocks of filters of the category and search pages (Search > Facets) are of a **type**: category list, price range, in stock, product option, product attribute. This tutorial adds a **Brand** type, so that "Brand" appears in the list of the administration and filters the products.

## How it works

Each type is a PHP class tagged with `#[AsFacetType]`. It knows how to read its selection in the query string, filter the products, count the values and prepare what the page displays. The five built-in types are written the same way (`src/Search/Facet/Type/`), so they are good examples.

## 1. Index the field

A facet counts the values of an indexed field. Add the field with a document contributor, see [Index and search a custom field](custom-indexed-field.md). For the brand, a `keyword` field named `brand`:

```php
public function getMapping(): array
{
    return ['brand' => ['type' => 'keyword']];
}
```

## 2. Write the facet type

For a list of the values of a keyword field, with counters and multiple selection, extend `AbstractTermsFacetType`:

```php
<?php

declare(strict_types=1);

namespace App\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\AbstractTermsFacetType;

#[AsFacetType(type: 'brand', label: 'app.facet.type.brand')]
final class BrandFacetType extends AbstractTermsFacetType
{
    protected function getField(): string
    {
        return 'brand';        // the indexed field
    }

    protected function getParameter(): string
    {
        return 'brand';        // ?brand[]=acme&brand[]=zen
    }
}
```

With the default `autoconfigure: true` of Symfony the class is registered by its attribute; nothing else is needed.

| `#[AsFacetType]` argument | Meaning |
|---|---|
| `type` | Key stored with the blocks, 32 characters at most. Never change it once blocks use it. |
| `label` | Translation key (domain `messages`) of the name shown in the administration. |
| `limit` | `true` (default): the administration offers "Maximum values shown". |
| `priority` | Order in the administration: higher first (built-in types are 100 to 60). |

To change what is displayed for a value (a code to a name), override `getValueLabel(string $value, string $localeCode): string`.

## 3. Translate the label

```yaml
# translations/messages.en.yaml
app:
    facet:
        type:
            brand: Brand
```

## 4. Use it

In **Search > Facets**, add a block and choose **Brand**. Several selected brands widen the results (OR), several blocks narrow them (AND), exactly like the other blocks. The block keeps listing the brands that are still reachable from its own selection. Facet changes never need a reindexation; indexing the `brand` field does (`akawaka:opensearch:reindex`).

The block is displayed by `@AKAWAKASyliusOpenSearchPlugin/shop/shared/facets/values.html.twig`.

## Another kind of facet

Anything that is not a list of terms (a rating range, a slider...) implements `FacetTypeInterface`, or extends `AbstractFacetType` which provides sensible defaults:

| Method | Role |
|---|---|
| `readSelection(Request)` | What the visitor selected; available as `$criteria->selections['your_type']`. |
| `buildFilters(SearchCriteria)` | The filters of the selection, by filter key. |
| `getFilterKey(FacetDefinition)` | The key of the filter this facet owns: it is left out of its own counts. |
| `createDefinition(...)` | What to compute for a block (the code, the limit...). |
| `buildAggregation(FacetDefinition)` | The OpenSearch aggregations counting the values. |
| `parse(array)` | The response of the aggregation as plain arrays. |
| `buildView(FacetViewContext)` | What the template displays, or `null` to hide the block. |

`buildView()` returns `title` and `values` (each with `label`, `count`, `selected` and `query`, the query string of its link, see `QueryStringHelper::toggle()`) for the default template, or any data together with a `template` key naming your own Twig template, which receives `facet`, `route` and `route_params`.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| The type is not in the list of the administration | The class is not a service or has no `#[AsFacetType]`: with `autoconfigure` disabled, add the tag `akawaka_sylius_open_search.facet_type`. |
| `LogicException` "declared by ... and ..." | Two classes use the same `type`. |
| The block never appears on the page | The field is empty in the index: run `akawaka:opensearch:reindex`. Blocks without a value to show are hidden. |
| A block stays in the administration after the class was deleted | It is ignored by the pages; remove it in **Search > Facets**. |
