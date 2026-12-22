<?php

declare(strict_types=1);

namespace BeSmartAndPro\TikTokBusinessBundle;

use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

final readonly class Account
{
    public function __construct(
        public string|null $appId,
        #[\SensitiveParameter] public string|null $appSecret,
        public string|null $advertiserId,
        public string|null $redirectUri,
    ) {
        if (($appId === null) !== ($appSecret === null)) {
            throw new InvalidConfigurationException('Configure app_id and app_secret together.');
        }

        foreach (['app_id' => $appId, 'app_secret' => $appSecret, 'advertiser_id' => $advertiserId] as $key => $value) {
            if ($value !== null && trim($value) === '') {
                throw new InvalidConfigurationException(
                    sprintf('The tiktok_business option "%s" must not be blank.', $key),
                );
            }
        }

        if ($redirectUri !== null) {
            $parts = parse_url($redirectUri);

            if (
                !filter_var($redirectUri, FILTER_VALIDATE_URL) || $parts === false
                || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            ) {
                throw new InvalidConfigurationException('The tiktok_business redirect_uri must be an HTTP(S) URL.');
            }
        }
    }

    /** @return array{appSecret: string|null} */
    public function __debugInfo(): array
    {
        return ['appSecret' => $this->appSecret === null ? null : '[redacted]'];
    }
}
