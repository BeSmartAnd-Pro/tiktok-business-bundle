<?php

declare(strict_types=1);

namespace BeSmartAndPro\TikTokBusinessBundle\Tests\Fixtures;

use BeSmartAndPro\TikTokBusinessSdk\Client;
use BeSmartAndPro\TikTokBusinessSdk\Dto\ListRequest;

final readonly class CampaignReader
{
    public function __construct(public Client $client)
    {
    }

    /** @return list<string> */
    public function campaignIds(string $advertiserId): array
    {
        $page = $this->client->campaigns->list(new ListRequest($advertiserId));

        return array_map(static fn ($campaign): string => $campaign->id, $page->items);
    }
}
