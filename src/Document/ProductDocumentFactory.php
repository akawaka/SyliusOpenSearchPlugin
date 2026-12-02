<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\DocumentFieldContributorInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;

/** Builds a document by passing it through the chain of contributors. */
final class ProductDocumentFactory implements ProductDocumentFactoryInterface
{
    /** @var iterable<DocumentFieldContributorInterface> */
    private readonly iterable $contributors;

    /** @param iterable<DocumentFieldContributorInterface>|null $contributors ordered by priority; the built-in ones by default */
    public function __construct(?iterable $contributors = null)
    {
        $this->contributors = $contributors ?? DefaultContributors::create();
    }

    public function create(ProductInterface $product, ChannelInterface $channel, string $localeCode): array
    {
        $context = DocumentContext::create($product, $channel, $localeCode);

        $document = [];
        foreach ($this->contributors as $contributor) {
            $document = $contributor->contribute($context, $document);
        }

        return $document;
    }
}
