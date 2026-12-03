# Tutorial: add a sort

The "Sort" menu of the search page and of the category pages lists **sorts**: relevance, newest first, name, price... This tutorial adds a **Best rated** sort, so that it appears in the menu and orders the products by their average rating (`?sort=rating_desc`).

## How it works

Each sort is a PHP class tagged with `#[AsSort]`. It returns the `sort` clause of the OpenSearch request; the attribute gives its key (the value of the `sort` query parameter), its label and the pages that offer it. The seven built-in sorts are written the same way (`src/Search/Sort/Type/`), so they are good examples.

An unknown `sort` value, or a sort the page does not offer, falls back to the default sort of the page: relevance on the search page, position on a category page.

## 1. Index the field

A sort orders by an indexed field. Add the field with a document contributor, see [Index and search a custom field](custom-indexed-field.md). For the rating, a `float` field named `rating`:

```php
public function getMapping(): array
{
    return ['rating' => ['type' => 'float']];
}
```

The index mapping is strict: sorting on a field that is not mapped makes OpenSearch fail.

## 2. Write the sort

```php
<?php

declare(strict_types=1);

namespace App\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortInterface;

#[AsSort(key: 'rating_desc', label: 'app.sort.rating_desc')]
final class RatingDescSort implements SortInterface
{
    public function buildSort(SearchCriteria $criteria): array
    {
        return [
            ['rating' => ['order' => 'desc', 'missing' => '_last']],
            ['id' => 'asc'],   // unique tiebreaker: keeps the pagination stable
        ];
    }
}
```

With the default `autoconfigure: true` of Symfony the class is registered by its attribute; nothing else is needed.

| `#[AsSort]` argument | Meaning |
|---|---|
| `key` | Value of `?sort=`. Never change it once links to it are published. |
| `label` | Translation key of the name shown in the "Sort" menu. |
| `translationDomain` | Domain of the label (default `messages`). |
| `search` | `true` (default): the search page offers the sort. |
| `taxon` | `true` (default): the category pages offer the sort. |
| `priority` | Order in the menu: higher first (built-in sorts are 100 to 50). |

`buildSort()` receives the `SearchCriteria` of the request: `$criteria->taxonScope` is the code of the category being listed (or `null` on the search page), `$criteria->localeCode` and `$criteria->channelCode` are also available. Use `'_score'` to order by relevance.

## 3. Translate the label

```yaml
# translations/messages.en.yaml
app:
    sort:
        rating_desc: Best rated
```

## 4. Use it

Clear the cache (`bin/console cache:clear`) and reindex if you added a field (`bin/console akawaka:opensearch:reindex`). The sort appears in the "Sort" menu of both pages and can be linked directly: `/en_US/search?q=mug&sort=rating_desc`. The current sort is kept by the filters, the page size and the pagination.

To offer a sort on the search page only (it needs a search text, like relevance), set `taxon: false`; to offer it on category pages only, set `search: false`.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| The sort is not in the menu | The class is not a service or has no `#[AsSort]`: with `autoconfigure` disabled, add the tag `akawaka_sylius_open_search.sort`. Also check `search` and `taxon`. |
| `?sort=...` is ignored | The key is unknown or not offered by this page: the default sort is used. |
| `LogicException` "declared by ... and ..." | Two classes use the same `key`. |
| The search answers `503` or the order is wrong | The field is not mapped or empty in the index: write its contributor and run `akawaka:opensearch:reindex`. |
