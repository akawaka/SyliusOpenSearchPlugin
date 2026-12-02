<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Index;

use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;

/** Lists the (channel, locale) pairs, i.e. the indices, the plugin maintains. */
class IndexTargetProvider
{
    /** @param ChannelRepositoryInterface<ChannelInterface> $channelRepository */
    public function __construct(private readonly ChannelRepositoryInterface $channelRepository)
    {
    }

    /** @return array<int, array{0: string, 1: string}> channel code and locale code */
    public function getTargets(?string $channelCode = null, ?string $localeCode = null): array
    {
        $targets = [];

        /** @var ChannelInterface $channel */
        foreach ($this->channelRepository->findAll() as $channel) {
            if (null !== $channelCode && $channel->getCode() !== $channelCode) {
                continue;
            }

            foreach ($channel->getLocales() as $locale) {
                if (null !== $localeCode && $locale->getCode() !== $localeCode) {
                    continue;
                }

                $targets[] = [(string) $channel->getCode(), (string) $locale->getCode()];
            }
        }

        return $targets;
    }
}
