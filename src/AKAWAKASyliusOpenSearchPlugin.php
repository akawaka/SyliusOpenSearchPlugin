<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin;

use AKAWAKA\SyliusOpenSearchPlugin\DependencyInjection\Compiler\DocumentContributorPass;
use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Compiler\DoctrineOrmMappingsPass;
use Sylius\Bundle\CoreBundle\Application\SyliusPluginTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class AKAWAKASyliusOpenSearchPlugin extends Bundle
{
    use SyliusPluginTrait;

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new DocumentContributorPass());
        $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver(
            [__NAMESPACE__ . '\\Entity'],
            [__DIR__ . '/Entity'],
        ));
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
