<?php

declare(strict_types=1);

namespace BeSmartAndPro\TikTokBusinessBundle\Tests\Fixtures;

use BeSmartAndPro\TikTokBusinessBundle\Account;
use BeSmartAndPro\TikTokBusinessBundle\ClientFactory;
use BeSmartAndPro\TikTokBusinessBundle\TikTokBusinessBundle;
use BeSmartAndPro\TikTokBusinessSdk\Http\ApiConfiguration;
use BeSmartAndPro\TikTokBusinessSdk\Http\Transport;
use BeSmartAndPro\TikTokBusinessSdk\Resource\Authentication;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpKernel\Kernel;

final class TestKernel extends Kernel
{
    /** @param array<string, mixed>|string $configuration */
    public function __construct(private readonly array|string $configuration, private readonly string $directory)
    {
        parent::__construct('test', true);
    }

    /** @return iterable<TikTokBusinessBundle> */
    public function registerBundles(): iterable
    {
        yield new TikTokBusinessBundle();
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $config = $this->configuration;

        if (is_string($config)) {
            $loader->load(__DIR__ . '/' . $config);
        }

        $loader->load(static function (ContainerBuilder $container) use ($config): void {
            if (is_array($config)) {
                $container->loadFromExtension('tiktok_business', $config);
            }

            $env = [
                'TIKTOK_APP_ID' => '123',
                'TIKTOK_APP_SECRET' => 'test-app-secret',
                'TIKTOK_ACCESS_TOKEN' => 'single-token',
                'TIKTOK_ADVERTISER_ID' => '111',
                'TIKTOK_REDIRECT_URI' => 'https://example.test/tiktok/callback',
                'TIKTOK_EU_TOKEN' => 'eu-token',
                'TIKTOK_US_TOKEN' => 'us-token',
            ];

            foreach ($env as $key => $value) {
                $container->setParameter('env(' . $key . ')', $value);
            }

            $container->register('test.http', MockHttpClient::class)
                ->setFactory([MockApi::class, 'create'])
                ->setArguments([false]);
            $container->setAlias('tiktok_business.http_client', 'test.http');

            $container->register('test.override_http', MockHttpClient::class)
                ->setFactory([MockApi::class, 'create'])
                ->setArguments([true]);
            $container->register('test.factories', Psr17Factory::class);
            $factories = new Reference('test.factories');
            $container->register('test.psr18', Psr18Client::class)
                ->setArguments([new Reference('test.override_http'), $factories, $factories]);
            $container->register('test.override_configuration', ApiConfiguration::class)
                ->setArguments(['https://override.example.test/open_api']);
            $container->register('test.override_transport', Transport::class)->setArguments([
                new Reference('test.psr18'),
                $factories,
                $factories,
                new Reference('test.override_configuration'),
            ]);

            foreach ([Account::class, Authentication::class, ClientFactory::class] as $id) {
                $container->setAlias('test.' . $id, $id)->setPublic(true);
            }

            if (in_array($config, ['single.yaml', 'named.yaml'], true)) {
                $container->register(CampaignReader::class)
                    ->setAutowired(true)
                    ->setPublic(true);
            }

            if ($config === 'named.yaml') {
                $container->register(AmericaCampaignReader::class)
                    ->setAutowired(true)
                    ->setPublic(true);
            }
        });
    }

    public function getCacheDir(): string
    {
        return $this->directory;
    }

    public function getBuildDir(): string
    {
        return $this->directory;
    }

    protected function getContainerClass(): string
    {
        return 'TikTokTestContainer_' . basename($this->directory);
    }
}
