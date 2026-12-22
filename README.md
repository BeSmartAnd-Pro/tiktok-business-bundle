# TikTok Business Bundle

Symfony integration for `besmartand-pro/tiktok-business-sdk` 0.1. Requires PHP 8.4
or 8.5 and Symfony 7.4, 8.1, or 8.2.

## Installation

Once both packages are available from Composer, install the bundle.

```sh
composer require besmartand-pro/tiktok-business-bundle
```

Add the following entry to the array in `config/bundles.php`.

```php
BeSmartAndPro\TikTokBusinessBundle\TikTokBusinessBundle::class => ['all' => true],
```

## Configuration and usage

Use this configuration in `config/packages/tiktok_business.yaml`.

```yaml
tiktok_business:
  account:
    app_id: '%env(TIKTOK_APP_ID)%'
    app_secret: '%env(TIKTOK_APP_SECRET)%'
    access_token: '%env(TIKTOK_ACCESS_TOKEN)%'
    advertiser_id: '%env(TIKTOK_ADVERTISER_ID)%'
    redirect_uri: '%env(TIKTOK_REDIRECT_URI)%'
```

Supply these values through environment variables or Symfony Secrets. Use strings
for account IDs. Only `access_token` is needed to autowire the SDK client. When
configured, `app_id` and `app_secret` are supplied together. The autowirable
`Account` object exposes them alongside `advertiserId` and `redirectUri`.

```php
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
```

The SDK takes the advertiser ID per call. Pass `Account::$advertiserId` if you
want to use the configured account context. For OAuth, inject the SDK's
`Resource\Authentication`. Supply the authorization URL generated in TikTok My
Apps and register the same callback URI there. Use the configured app credentials
for `exchangeCode()` after the application has validated OAuth state.

## Named clients and runtime tokens

Replace `account` with `clients` to configure multiple accounts.

```yaml
tiktok_business:
  default_client: europe
  clients:
    europe:
      access_token: '%env(TIKTOK_EU_TOKEN)%'
    america:
      access_token: '%env(TIKTOK_US_TOKEN)%'
```

Use the SDK type `Client` to inject the default. To select a named client, put
`#[Autowire(service: 'tiktok_business.client.america')]` on a constructor
parameter of that type. Each account's context is available as
`tiktok_business.account.<name>`.

For per-user tokens, omit `access_token`, inject
`BeSmartAndPro\TikTokBusinessBundle\ClientFactory`, and call
`$factory->create($accessToken)` to obtain a new SDK client. Only accounts with
a configured token register a client service. The factory and OAuth service
also work with an empty configuration.

## Transport

The default is Symfony HttpClient through its PSR-18 adapter and Nyholm PSR-17
factories. `http.timeout` is the idle timeout in seconds (default 10).
`api.version` accepts `v1.3`. `api.max_retries` configures the SDK's opt-in read
retries (default 0, maximum 3).

Set `http.psr18_client`, `http.request_factory`, `http.stream_factory` or
`http.response_factory` to your own service IDs as needed. The response factory
and timeout apply to the default adapter. To replace the complete pipeline, set
`http.transport` to a service of the SDK's `Http\Transport` type. With a custom
transport, that service owns all HTTP and API settings.

## Development before publication

Keep the bundle and SDK checkouts side by side. In the bundle directory, install the dependencies and run the checks.

```sh
php tools/composer-manifest.php local
COMPOSER=composer.local.json composer install
COMPOSER=composer.local.json composer check
COMPOSER=composer.local.json composer audit
```

The script generates an ignored Composer manifest and binds the SDK checkout to
version 0.1.0 for local testing. Composer uses the checkout directly when it can
symlink it. Run the SDK's own `composer install` and `composer check` inside the
SDK directory to test changes there. For a specific Symfony series, pass
`local 7.4`, `local 8.1`, or `local 8.2`, then use `composer update` with the
same `COMPOSER` setting.

CI checks out the two repositories side by side. Repository variables
`TIKTOK_SDK_REPOSITORY` and `TIKTOK_SDK_REF` can select an SDK repository and
ref. For a private SDK repository, configure `TIKTOK_SDK_READ_TOKEN` with
read-only contents access. Fork pull requests cannot use that secret. A
maintainer can use a trusted branch to run the checkout job in that case.
Set `TIKTOK_SDK_PUBLISHED=true` after publication to add dependency resolution
from Composer without the SDK checkout.

The kernel tests use the SDK's campaign and token fixtures and a mock HTTP client.
