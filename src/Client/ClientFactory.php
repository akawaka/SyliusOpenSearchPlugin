<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Client;

use OpenSearch\Client;
use OpenSearch\ClientBuilder;

final class ClientFactory
{
    /**
     * @param array{hosts: array<int, string>, username: ?string, password: ?string, ssl_verification: bool} $connection
     */
    public static function create(array $connection): Client
    {
        $builder = ClientBuilder::create()
            ->setHosts($connection['hosts'])
            ->setSSLVerification($connection['ssl_verification'])
        ;

        if (null !== $connection['username'] && null !== $connection['password']) {
            $builder->setBasicAuthentication($connection['username'], $connection['password']);
        }

        return $builder->build();
    }
}
