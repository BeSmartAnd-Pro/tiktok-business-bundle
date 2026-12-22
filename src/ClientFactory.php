<?php

declare(strict_types=1);

namespace BeSmartAndPro\TikTokBusinessBundle;

use BeSmartAndPro\TikTokBusinessSdk\Client;
use BeSmartAndPro\TikTokBusinessSdk\Http\Transport;

final readonly class ClientFactory
{
    public function __construct(private Transport $transport)
    {
    }

    public function create(#[\SensitiveParameter] string $accessToken): Client
    {
        return new Client($this->transport, $accessToken);
    }
}
