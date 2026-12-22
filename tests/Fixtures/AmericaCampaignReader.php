<?php

declare(strict_types=1);

namespace BeSmartAndPro\TikTokBusinessBundle\Tests\Fixtures;

use BeSmartAndPro\TikTokBusinessSdk\Client;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class AmericaCampaignReader
{
    public function __construct(
        #[Autowire(service: 'tiktok_business.client.america')]
        public Client $client,
    ) {
    }
}
