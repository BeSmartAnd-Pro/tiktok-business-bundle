<?php

declare(strict_types=1);

namespace BeSmartAndPro\TikTokBusinessBundle\Tests\Fixtures;

use PHPUnit\Framework\Assert;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MockApi
{
    public static function create(bool $override): MockHttpClient
    {
        return new MockHttpClient(static function (
            string $method,
            string $url,
            array $options,
        ) use ($override): MockResponse {
            $host = $override ? 'override.example.test' : 'business-api.tiktok.com';
            Assert::assertSame($host, parse_url($url, PHP_URL_HOST));
            $headers = $options['normalized_headers'] ?? null;
            Assert::assertIsArray($headers);
            $path = parse_url($url, PHP_URL_PATH);

            if ($path === '/open_api/v1.3/oauth2/access_token/') {
                Assert::assertSame('POST', $method);
                Assert::assertArrayNotHasKey('access-token', $headers);
                Assert::assertSame(
                    '{"app_id":"123","secret":"test-app-secret","auth_code":"test-code"}',
                    $options['body'] ?? null,
                );

                return new MockResponse(self::fixture('token'));
            }

            Assert::assertSame('GET', $method);
            Assert::assertSame('/open_api/v1.3/campaign/get/', $path);
            $queryString = parse_url($url, PHP_URL_QUERY);
            Assert::assertIsString($queryString);
            parse_str($queryString, $query);
            $advertiserId = $query['advertiser_id'] ?? null;
            Assert::assertIsString($advertiserId);
            $expected = match ($advertiserId) {
                '111' => 'single-token',
                '222' => 'eu-token',
                '333' => 'us-token',
                '444' => 'dynamic-token',
                '555' => 'another-dynamic-token',
                default => throw new \LogicException('Unexpected advertiser ID.'),
            };

            Assert::assertSame(['Access-Token: ' . $expected], $headers['access-token'] ?? null);

            return new MockResponse(self::fixture('campaigns'));
        });
    }

    private static function fixture(string $name): string
    {
        $body = file_get_contents(__DIR__ . '/' . $name . '.json');

        if ($body === false) {
            throw new \RuntimeException('Unable to read the SDK fixture.');
        }

        return $body;
    }
}
