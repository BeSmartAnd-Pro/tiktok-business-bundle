<?php

declare(strict_types=1);

namespace BeSmartAndPro\TikTokBusinessBundle;

use BeSmartAndPro\TikTokBusinessSdk\Client;
use BeSmartAndPro\TikTokBusinessSdk\Http\ApiConfiguration;
use BeSmartAndPro\TikTokBusinessSdk\Http\Transport;
use BeSmartAndPro\TikTokBusinessSdk\Resource\Authentication;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * @phpstan-type AccountConfig array{
 *     app_id: string|null, app_secret: string|null, advertiser_id: string|null,
 *     redirect_uri: string|null, access_token: string|null
 * }
 */
final class TikTokBusinessBundle extends AbstractBundle
{
    protected string $extensionAlias = 'tiktok_business';

    public function configure(DefinitionConfigurator $definition): void
    {
        $root = $definition->rootNode();
        $this->accountNodes($root->children()->arrayNode('account'));
        $this->accountNodes($root->children()->arrayNode('clients')->useAttributeAsKey('name')->arrayPrototype());

        $root->children()->scalarNode('default_client')->cannotBeEmpty()->defaultNull()
            ->validate()->ifTrue(self::isNotString(...))->thenInvalid('Expected a client name as a string.');

        $api = $root->children()->arrayNode('api')->addDefaultsIfNotSet()->children();
        $api->enumNode('version')->values(['v1.3'])->defaultValue('v1.3');
        $api->integerNode('max_retries')->min(0)->max(3)->defaultValue(0);

        $http = $root->children()->arrayNode('http')->addDefaultsIfNotSet()->children();
        $http->floatNode('timeout')->min(0.001)->defaultValue(10.0);

        foreach (['psr18_client', 'request_factory', 'stream_factory', 'response_factory', 'transport'] as $name) {
            $http->scalarNode($name)->cannotBeEmpty()->defaultNull()
                ->validate()->ifTrue(self::isNotString(...))->thenInvalid('Expected a string.');
        }
    }

    /**
     * @param array{
     *     account?: AccountConfig,
     *     clients?: array<array-key, AccountConfig>,
     *     default_client: string|null,
     *     api: array{version: string, max_retries: int},
     *     http: array{
     *         timeout: float, psr18_client: string|null, request_factory: string|null,
     *         stream_factory: string|null, response_factory: string|null, transport: string|null
     *     }
     * } $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $accounts = $config['clients'] ?? [];

        if (isset($config['account']) && $accounts !== []) {
            throw new InvalidConfigurationException('Use either tiktok_business.account or tiktok_business.clients.');
        }

        if ($accounts === []) {
            $accounts = ['default' => $config['account'] ?? [
                'app_id' => null,
                'app_secret' => null,
                'advertiser_id' => null,
                'redirect_uri' => null,
                'access_token' => null,
            ]];
        }

        $default = $config['default_client'] ?? array_key_first($accounts);

        if (!isset($accounts[$default]) || (count($accounts) > 1 && $config['default_client'] === null)) {
            throw new InvalidConfigurationException('Set tiktok_business.default_client to a configured client name.');
        }

        $transport = $this->registerTransport($config, $builder);
        $builder->register(ClientFactory::class)->setArguments([$transport]);
        $builder->register(Authentication::class)->setArguments([$transport]);

        foreach ($accounts as $name => $account) {
            if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_-]*$/D', $name)) {
                throw new InvalidConfigurationException('Client names must match [a-z][a-z0-9_-]*.');
            }

            $accountId = 'tiktok_business.account.' . $name;
            $builder->register($accountId, Account::class)->setArguments([
                $account['app_id'],
                $account['app_secret'],
                $account['advertiser_id'],
                $account['redirect_uri'],
            ]);

            if ($name === $default) {
                $builder->setAlias(Account::class, $accountId);
            }

            if ($account['access_token'] === null) {
                continue;
            }

            $clientId = 'tiktok_business.client.' . $name;
            $builder->register($clientId, Client::class)
                ->setFactory([new Reference(ClientFactory::class), 'create'])
                ->setArguments([$account['access_token']]);

            if ($name === $default) {
                $builder->setAlias(Client::class, $clientId);
            }
        }
    }

    private static function isNotString(mixed $value): bool
    {
        return $value !== null && !is_string($value);
    }

    private function accountNodes(ArrayNodeDefinition $account): void
    {
        foreach (['app_id', 'app_secret', 'advertiser_id', 'redirect_uri', 'access_token'] as $name) {
            $account->children()->scalarNode($name)->defaultNull()
                ->validate()->ifTrue(self::isNotString(...))->thenInvalid('Expected a string.');
        }
    }

    /**
     * @param array{
     *     api: array{version: string, max_retries: int},
     *     http: array{
     *         timeout: float, psr18_client: string|null, request_factory: string|null,
     *         stream_factory: string|null, response_factory: string|null, transport: string|null
     *     }
     * } $config
     */
    private function registerTransport(array $config, ContainerBuilder $builder): Reference
    {
        $http = $config['http'];

        if ($http['transport'] !== null) {
            return new Reference($http['transport']);
        }

        $builder->register('tiktok_business.psr17', Psr17Factory::class);
        $requestFactory = new Reference($http['request_factory'] ?? 'tiktok_business.psr17');
        $streamFactory = new Reference($http['stream_factory'] ?? 'tiktok_business.psr17');
        $responseFactory = new Reference($http['response_factory'] ?? 'tiktok_business.psr17');
        $clientId = $http['psr18_client'] ?? 'tiktok_business.psr18';

        if ($http['psr18_client'] === null) {
            $builder->register('tiktok_business.http_client')
                ->setFactory([HttpClient::class, 'create'])
                ->setArguments([['timeout' => $http['timeout'], 'max_redirects' => 0]]);
            $builder->register($clientId, Psr18Client::class)->setArguments([
                new Reference('tiktok_business.http_client'),
                $responseFactory,
                $streamFactory,
            ]);
        }

        $builder->register('tiktok_business.api_configuration', ApiConfiguration::class)->setArguments([
            '$version' => $config['api']['version'],
            '$maxRetries' => $config['api']['max_retries'],
        ]);
        $builder->register('tiktok_business.transport', Transport::class)->setArguments([
            new Reference($clientId),
            $requestFactory,
            $streamFactory,
            new Reference('tiktok_business.api_configuration'),
        ]);

        return new Reference('tiktok_business.transport');
    }
}
