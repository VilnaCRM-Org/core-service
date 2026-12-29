<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Infrastructure\Resolver\OfrepFeatureFlagResolver;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OfrepFeatureFlagResolverTest extends UnitTestCase
{
    private const RELAY = 'http://flags.flags.svc.cluster.local:1031';

    public function testAsksTheRelayWithAHashOfTheUser(): void
    {
        $response = new MockResponse('{"key":"core-service.new-search","value":true}');

        self::assertTrue(
            $this->resolver($response, self::RELAY . '/')->isEnabled('core-service.new-search', 'user-1')
        );
        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame(
            self::RELAY . '/ofrep/v1/evaluate/flags/core-service.new-search',
            $response->getRequestUrl()
        );
        $options = $response->getRequestOptions();
        self::assertSame(
            ['context' => ['targetingKey' => hash('sha256', 'user-1')]],
            json_decode($options['body'], true)
        );
        self::assertSame(0.09, $options['timeout']);
        self::assertSame(0.09, $options['max_duration']);
        self::assertSame(0, $options['max_redirects']);
        self::assertSame([CURLOPT_QUICK_EXIT => true], $options['extra']['curl']);
    }

    public function testAsksNothingForANameThatNoFlagCanHave(): void
    {
        $names = ['', '..', 'website.a', 'xcore-service.a', 'core-service.', 'core-service.A', "core-service.a\n",
            'core-service.a/..', 'core-service.a_b', 'core-service.a-',
        ];
        foreach ($names as $name) {
            $client = new MockHttpClient(new MockResponse('{"value":true}'));
            $resolver = new OfrepFeatureFlagResolver($client, new NullLogger(), self::RELAY);

            self::assertFalse($resolver->isEnabled($name, 'user-1'));
            self::assertSame(0, $client->getRequestsCount());
        }
    }

    public function testOnlyTrueTurnsAFlagOn(): void
    {
        foreach (['{"value":false}', '{"value":"true"}', '{"value":1}', '{"value":null}', '{}'] as $body) {
            self::assertFalse($this->resolver(new MockResponse($body))->isEnabled('core-service.flag', 'user-1'));
        }
    }

    public function testAnErrorOfTheRelayTurnsTheFlagOffAndIsLogged(): void
    {
        $responses = [
            new MockResponse('{"errorCode":"FLAG_NOT_FOUND"}', ['http_code' => 404]),
            new MockResponse('{"value":true}', ['http_code' => 500]),
            new MockResponse('{"value":true}', ['http_code' => 302, 'response_headers' => ['Location: http://a.test']]),
            new MockResponse('no json'),
            new MockResponse([new TransportException('The relay is down.')]),
        ];

        foreach ($responses as $response) {
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects($this->once())->method('warning')->with(
                'The feature flag is off, because the relay gave no answer',
                $this->callback(static fn (array $context): bool => $context['flag'] === 'core-service.flag'
                    && $context['error_code'] === 'flag_relay_unavailable'
                    && $context['exception'] instanceof \Throwable)
            );

            self::assertFalse((new OfrepFeatureFlagResolver(
                new MockHttpClient($response),
                $logger,
                self::RELAY
            ))->isEnabled('core-service.flag', 'user-1'));
        }
    }

    public function testAsksNothingWithoutARelay(): void
    {
        $client = new MockHttpClient(new MockResponse('{"value":true}'));

        self::assertFalse((new OfrepFeatureFlagResolver($client, new NullLogger(), ''))->isEnabled('core-service.flag', 'user-1'));
        self::assertSame(0, $client->getRequestsCount());
    }

    private function resolver(MockResponse $response, string $relay = self::RELAY): OfrepFeatureFlagResolver
    {
        return new OfrepFeatureFlagResolver(new MockHttpClient($response), new NullLogger(), $relay);
    }
}
