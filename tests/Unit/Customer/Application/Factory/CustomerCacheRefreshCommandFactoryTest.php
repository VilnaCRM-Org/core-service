<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Application\Factory;

use App\Core\Customer\Application\Factory\CustomerCacheRefreshCommandFactory;
use App\Core\Customer\Domain\Event\CustomerCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerDeletedEvent;
use App\Core\Customer\Domain\Event\CustomerUpdatedEvent;
use App\Core\Customer\Infrastructure\Collection\CustomerCachePolicyCollection;
use App\Core\Customer\Infrastructure\Resolver\CustomerCacheRefreshTargetResolver;
use App\Tests\Unit\UnitTestCase;
use InvalidArgumentException;
use ReflectionMethod;

final class CustomerCacheRefreshCommandFactoryTest extends UnitTestCase
{
    private CustomerCacheRefreshCommandFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->factory = new CustomerCacheRefreshCommandFactory(
            new CustomerCacheRefreshTargetResolver()
        );
    }

    public function testCreatesDetailRefreshCommandForCreatedEvent(): void
    {
        $event = new CustomerCreatedEvent(
            'customer-1',
            'event-1',
            '2026-04-27T10:00:00+00:00'
        );

        $commands = iterator_to_array($this->factory->createForCreatedEvent($event));

        self::assertCount(1, $commands);
        self::assertSame(CustomerCachePolicyCollection::FAMILY_DETAIL, $commands[0]->family());
        self::assertSame('customer_id', $commands[0]->identifierName());
        self::assertSame('customer-1', $commands[0]->identifierValue());
        self::assertSame('customer.created', $commands[0]->sourceName());
        self::assertSame('event-1', $commands[0]->sourceId());
    }

    public function testCreatesDetailRefreshCommandForUpdatedEvent(): void
    {
        $event = new CustomerUpdatedEvent(
            'customer-1',
            'event-2',
            '2026-04-27T10:00:00+00:00'
        );

        $commands = iterator_to_array($this->factory->createForUpdatedEvent($event));

        self::assertCount(1, $commands);
        self::assertSame('customer-1', $commands[0]->identifierValue());
        self::assertSame(
            CustomerCachePolicyCollection::REFRESH_SOURCE_REPOSITORY,
            $commands[0]->refreshSource()
        );
    }

    public function testDeletedEventCreatesInvalidateOnlyRefreshCommand(): void
    {
        $event = new CustomerDeletedEvent(
            'customer-1',
            'event-3',
            '2026-04-27T10:00:00+00:00'
        );

        $commands = iterator_to_array($this->factory->createForDeletedEvent($event));

        self::assertCount(1, $commands);
        self::assertSame(
            CustomerCachePolicyCollection::REFRESH_SOURCE_INVALIDATE_ONLY,
            $commands[0]->refreshSource()
        );
    }

    public function testRejectsTargetWithoutIdentifiers(): void
    {
        $event = new CustomerCreatedEvent(
            'customer-1',
            'event-1',
            '2026-04-27T10:00:00+00:00'
        );
        $method = new ReflectionMethod($this->factory, 'createCommand');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Missing identifiers in createCommand; targetResolver/createRefreshCommand need metadata. Target "customer.detail".'
        );

        $method->invoke($this->factory, [
            'context' => CustomerCachePolicyCollection::CONTEXT,
            'family' => CustomerCachePolicyCollection::FAMILY_DETAIL,
            'identifiers' => [],
        ], CustomerCachePolicyCollection::REFRESH_SOURCE_REPOSITORY, $event);
    }
}
