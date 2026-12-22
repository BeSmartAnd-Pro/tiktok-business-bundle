<?php

declare(strict_types=1);

namespace BeSmartAndPro\TikTokBusinessBundle\Tests;

use BeSmartAndPro\TikTokBusinessBundle\Account;
use BeSmartAndPro\TikTokBusinessBundle\ClientFactory;
use BeSmartAndPro\TikTokBusinessBundle\Tests\Fixtures\AmericaCampaignReader;
use BeSmartAndPro\TikTokBusinessBundle\Tests\Fixtures\CampaignReader;
use BeSmartAndPro\TikTokBusinessBundle\Tests\Fixtures\TestKernel;
use BeSmartAndPro\TikTokBusinessSdk\Dto\ListRequest;
use BeSmartAndPro\TikTokBusinessSdk\Resource\Authentication;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Filesystem\Filesystem;

final class BundleTest extends TestCase
{
    private TestKernel|null $kernel = null;
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/' . bin2hex(random_bytes(12));
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();

        (new Filesystem())->remove($this->directory);
    }

    public function testSingleYamlConfigAutowiresRealSdkAndSupportsOAuth(): void
    {
        $kernel = $this->boot('single.yaml');
        $container = $kernel->getContainer();
        $reader = $container->get(CampaignReader::class);
        $auth = $container->get('test.' . Authentication::class);
        $account = $container->get('test.' . Account::class);

        self::assertInstanceOf(CampaignReader::class, $reader);
        self::assertInstanceOf(Authentication::class, $auth);
        self::assertInstanceOf(Account::class, $account);
        self::assertSame('https://example.test/tiktok/callback', $account->redirectUri);
        self::assertSame('111', $account->advertiserId);
        self::assertSame('123', $account->appId);
        self::assertSame('test-app-secret', $account->appSecret);

        $ids = $reader->campaignIds($account->advertiserId);
        $token = $auth->exchangeCode($account->appId, $account->appSecret, 'test-code');

        self::assertSame(['1800000000000001'], $ids);
        self::assertSame('fixture-token-not-a-credential', $token->accessToken);
    }

    public function testNamedClientsKeepCredentialsSeparateAndUseCustomTransport(): void
    {
        $kernel = $this->boot('named.yaml');
        $container = $kernel->getContainer();
        $reader = $container->get(CampaignReader::class);
        $america = $container->get(AmericaCampaignReader::class);

        self::assertInstanceOf(CampaignReader::class, $reader);
        self::assertInstanceOf(AmericaCampaignReader::class, $america);
        self::assertNotSame($reader->client, $america->client);

        $first = $reader->campaignIds('222');
        $second = $america->client->campaigns->list(new ListRequest('333'));
        $third = $reader->campaignIds('222');

        self::assertSame(['1800000000000001'], $first);
        self::assertSame('1800000000000001', $second->items[0]->id);
        self::assertSame($first, $third);
    }

    public function testDefaultConfigurationSupportsMultipleRuntimeTokensWithoutFrameworkBundle(): void
    {
        $kernel = $this->boot([]);
        $container = $kernel->getContainer();
        $factory = $container->get('test.' . ClientFactory::class);
        $account = $container->get('test.' . Account::class);

        self::assertInstanceOf(ClientFactory::class, $factory);
        self::assertInstanceOf(Account::class, $account);
        self::assertNull($account->appId);
        self::assertFalse(class_exists('Symfony\Bundle\FrameworkBundle\FrameworkBundle'));

        $first = $factory->create('dynamic-token')->campaigns->list(new ListRequest('444'));
        $second = $factory->create('another-dynamic-token')->campaigns->list(new ListRequest('555'));

        self::assertSame('1800000000000001', $first->items[0]->id);
        self::assertSame('1800000000000001', $second->items[0]->id);
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationFailsAtBoot(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->boot($config);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'non-positive timeout' => [['http' => ['timeout' => 0.0]]];
        yield 'unsupported API version' => [['api' => ['version' => 'v2.0']]];
        yield 'retry limit' => [['api' => ['max_retries' => 4]]];
        yield 'invalid account name' => [['clients' => ['Invalid!' => []]]];
        yield 'unknown default account' => [['clients' => ['one' => []], 'default_client' => 'two']];
        yield 'ambiguous default' => [['clients' => ['one' => [], 'two' => []]]];
        yield 'mixed account settings' => [['account' => [], 'clients' => ['one' => []]]];
        yield 'non-string token' => [['account' => ['access_token' => 123]]];
    }

    /** @param array<string, mixed>|string $config */
    private function boot(array|string $config): TestKernel
    {
        $this->kernel = new TestKernel($config, $this->directory);
        $this->kernel->boot();

        return $this->kernel;
    }
}
