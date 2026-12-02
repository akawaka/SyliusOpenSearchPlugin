<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\EventListener;

use AKAWAKA\SyliusOpenSearchPlugin\EventListener\ProductChangeListener;
use AKAWAKA\SyliusOpenSearchPlugin\Message\SyncProducts;
use AKAWAKA\SyliusOpenSearchPlugin\Message\SyncTaxonProducts;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Sylius\Component\Core\Model\ChannelPricingInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductTaxonInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Product\Model\ProductTranslationInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Component\Taxonomy\Model\TaxonTranslationInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class ProductChangeListenerTest extends TestCase
{
    /** @var array<int, object> */
    private array $dispatched = [];

    public function test_a_product_change_is_sent_after_the_flush(): void
    {
        $listener = $this->listener();

        $listener->onFlush($this->event([$this->product(7)], [], []));
        self::assertSame([], $this->dispatched, 'nothing is sent before the flush succeeded');

        $listener->postFlush();
        self::assertEquals([new SyncProducts([7])], $this->dispatched);
    }

    public function test_every_related_entity_leads_to_its_product(): void
    {
        $product = $this->product(7);
        $variant = $this->createMock(ProductVariantInterface::class);
        $variant->method('getProduct')->willReturn($product);
        $pricing = $this->createMock(ChannelPricingInterface::class);
        $pricing->method('getProductVariant')->willReturn($variant);
        $translation = $this->createMock(ProductTranslationInterface::class);
        $translation->method('getTranslatable')->willReturn($this->product(8));
        $productTaxon = $this->createMock(ProductTaxonInterface::class);
        $productTaxon->method('getProduct')->willReturn($this->product(9));

        $listener = $this->listener();
        $listener->onFlush($this->event([], [$variant, $pricing, $translation, $productTaxon], []));
        $listener->postFlush();

        self::assertEquals([new SyncProducts([7, 8, 9])], $this->dispatched);
    }

    public function test_a_flush_changing_many_entities_sends_one_message(): void
    {
        $product = $this->product(7);
        $variants = [];
        for ($i = 0; $i < 5; ++$i) {
            $variant = $this->createMock(ProductVariantInterface::class);
            $variant->method('getProduct')->willReturn($product);
            $variants[] = $variant;
        }

        $listener = $this->listener();
        $listener->onFlush($this->event([$product], $variants, []));
        $listener->postFlush();

        self::assertEquals([new SyncProducts([7])], $this->dispatched);
    }

    public function test_the_id_of_a_new_product_is_read_once_it_is_saved(): void
    {
        $id = null;
        $product = $this->createMock(ProductInterface::class);
        $product->method('getId')->willReturnCallback(static function () use (&$id) { return $id; });

        $listener = $this->listener();
        $listener->onFlush($this->event([$product], [], []));
        $id = 42; // the database generated it during the flush
        $listener->postFlush();

        self::assertEquals([new SyncProducts([42])], $this->dispatched);
    }

    public function test_a_deleted_product_is_still_reported(): void
    {
        $listener = $this->listener();
        $listener->onFlush($this->event([], [], [$this->product(3)]));
        $listener->postFlush();

        self::assertEquals([new SyncProducts([3])], $this->dispatched);
    }

    public function test_taxon_changes_are_reported_by_taxon(): void
    {
        $taxon = $this->createMock(TaxonInterface::class);
        $taxon->method('getId')->willReturn(5);
        $translation = $this->createMock(TaxonTranslationInterface::class);
        $translation->method('getTranslatable')->willReturn($taxon);

        $listener = $this->listener();
        $listener->onFlush($this->event([], [$taxon, $translation], []));
        $listener->postFlush();

        self::assertEquals([new SyncTaxonProducts(5)], $this->dispatched);
    }

    public function test_unrelated_entities_are_ignored(): void
    {
        $listener = $this->listener();
        $listener->onFlush($this->event([new \stdClass()], [new \stdClass()], [new \stdClass()]));
        $listener->postFlush();

        self::assertSame([], $this->dispatched);
    }

    public function test_changes_are_not_sent_twice(): void
    {
        $listener = $this->listener();
        $listener->onFlush($this->event([$this->product(7)], [], []));
        $listener->postFlush();
        $listener->postFlush();

        self::assertCount(1, $this->dispatched);
    }

    public function test_a_cleared_entity_manager_forgets_pending_changes(): void
    {
        $listener = $this->listener();
        $listener->onFlush($this->event([$this->product(7)], [], []));
        $listener->onClear();
        $listener->postFlush();

        self::assertSame([], $this->dispatched);
    }

    public function test_large_changes_are_split_in_several_messages(): void
    {
        $products = array_map(fn (int $id): ProductInterface => $this->product($id), range(1, 250));

        $listener = $this->listener();
        $listener->onFlush($this->event($products, [], []));
        $listener->postFlush();

        self::assertCount(3, $this->dispatched);
    }

    public function test_a_messaging_failure_does_not_break_the_flush(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new \RuntimeException('broker down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $listener = new ProductChangeListener($bus, $logger, 'ProductTaxon');
        $listener->onFlush($this->event([$this->product(7)], [], []));
        $listener->postFlush();

        $this->addToAssertionCount(1);
    }

    private function listener(): ProductChangeListener
    {
        $this->dispatched = [];
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->dispatched[] = $message;

            return new Envelope($message);
        });

        return new ProductChangeListener($bus, $this->createMock(LoggerInterface::class), 'ProductTaxon');
    }

    private function product(int $id): ProductInterface
    {
        $product = $this->createMock(ProductInterface::class);
        $product->method('getId')->willReturn($id);

        return $product;
    }

    /**
     * @param array<int, object> $insertions
     * @param array<int, object> $updates
     * @param array<int, object> $deletions
     */
    private function event(array $insertions, array $updates, array $deletions): OnFlushEventArgs
    {
        $unitOfWork = $this->createMock(UnitOfWork::class);
        $unitOfWork->method('getScheduledEntityInsertions')->willReturn($insertions);
        $unitOfWork->method('getScheduledEntityUpdates')->willReturn($updates);
        $unitOfWork->method('getScheduledEntityDeletions')->willReturn($deletions);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);

        return new OnFlushEventArgs($entityManager);
    }
}
