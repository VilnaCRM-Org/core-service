# Complete Example: Command Handler with Business Metrics

This example demonstrates a fully instrumented command handler for Prometheus business metrics.

## Scenario

Creating a new customer with:

- Business metric emission for Prometheus
- Proper dimension usage
- Unit test coverage

---

## Full Implementation

```php
<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\CommandHandler;

use App\Core\Customer\Application\Command\CreateCustomerCommand;
use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Repository\CustomerRepositoryInterface;
use App\Core\Customer\Domain\ValueObject\CustomerEmail;
use App\Core\Customer\Domain\ValueObject\CustomerName;
use App\Shared\Domain\Bus\Event\DomainEventPublisherInterface;

final readonly class CreateCustomerCommandHandler
{
    public function __construct(
        private CustomerRepositoryInterface $repository,
        private DomainEventPublisherInterface $publisher
    ) {}

    public function __invoke(CreateCustomerCommand $command): void
    {
        // 1. Create domain entity
        $customer = Customer::create(
            id: $command->id,
            name: CustomerName::fromString($command->name),
            email: CustomerEmail::fromString($command->email)
        );

        // 2. Persist to repository
        $this->repository->save($customer);

        // 3. Publish domain events
        $events = $customer->pullDomainEvents();
        $this->publisher->publish(...$events);

        // 4. Metrics are emitted in domain event subscribers (best practice)
    }
}
```

---

## Exposed Series

After this handler ran once, `/metrics/app` shows:

```text
# TYPE customers_created_total counter
customers_created_total{endpoint="Customer",operation="create"} 1
```

Prometheus scrapes this from each pod.

---

## Unit Test for Event Subscriber

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Application\EventSubscriber;

use App\Core\Customer\Application\EventSubscriber\CustomerCreatedMetricsSubscriber;
use App\Core\Customer\Domain\Event\CustomerCreatedEvent;
use App\Shared\Application\Observability\Metric\ValueObject\MetricDimension;
use App\Shared\Infrastructure\Observability\Factory\MetricDimensionsFactory;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;

final class CustomerCreatedMetricsSubscriberTest extends UnitTestCase
{
    private BusinessMetricsEmitterSpy $metricsSpy;
    private CustomerCreatedMetricsSubscriber $subscriber;

    protected function setUp(): void
    {
        parent::setUp();

        $this->metricsSpy = new BusinessMetricsEmitterSpy();

        $dimensionsFactory = new MetricDimensionsFactory();
        $metricFactory = new \App\Core\Customer\Application\Factory\CustomersCreatedMetricFactory($dimensionsFactory);

        $this->subscriber = new CustomerCreatedMetricsSubscriber(
            $this->metricsSpy,
            $metricFactory
        );
    }

    public function testEmitsCustomerCreatedMetric(): void
    {
        $event = new CustomerCreatedEvent(
            customerId: '01JCXYZ1234567890ABCDEFGH',
            customerEmail: 'john.doe@example.com'
        );

        ($this->subscriber)($event);

        self::assertSame(1, $this->metricsSpy->count());

        foreach ($this->metricsSpy->emitted() as $metric) {
            self::assertSame('CustomersCreated', $metric->name());
            self::assertSame(1, $metric->value());
            self::assertSame('Customer', $metric->dimensions()->values()->get('Endpoint'));
            self::assertSame('create', $metric->dimensions()->values()->get('Operation'));
        }
    }

    public function testMetricHasCorrectDimensions(): void
    {
        $event = new CustomerCreatedEvent(
            customerId: '01JCXYZ1234567890ABCDEFGH',
            customerEmail: 'john.doe@example.com'
        );

        ($this->subscriber)($event);

        $this->metricsSpy->assertEmittedWithDimensions(
            'CustomersCreated',
            new MetricDimension('Endpoint', 'Customer'),
            new MetricDimension('Operation', 'create')
        );
    }

    public function testSubscribesToCorrectEvent(): void
    {
        $subscribedEvents = $this->subscriber->subscribedTo();

        self::assertCount(1, $subscribedEvents);
        self::assertContains(CustomerCreatedEvent::class, $subscribedEvents);
    }
}
```

---

## Example: Multiple Metrics via Event Subscriber

For operations that track multiple business values, use `MetricCollection` in an event subscriber:

```php
<?php

declare(strict_types=1);

namespace App\Core\Order\Application\EventSubscriber;

use App\Core\Order\Application\Factory\OrderItemCountMetricFactoryInterface;
use App\Core\Order\Application\Factory\OrdersPlacedMetricFactoryInterface;
use App\Core\Order\Application\Factory\OrderValueMetricFactoryInterface;
use App\Core\Order\Domain\Event\OrderPlacedEvent;
use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Metric\Collection\MetricCollection;
use App\Shared\Domain\Bus\Event\DomainEventSubscriberInterface;

final readonly class OrderPlacedMetricsSubscriber implements DomainEventSubscriberInterface
{
    public function __construct(
        private BusinessMetricsEmitterInterface $metricsEmitter,
        private OrdersPlacedMetricFactoryInterface $ordersPlacedMetricFactory,
        private OrderValueMetricFactoryInterface $orderValueMetricFactory,
        private OrderItemCountMetricFactoryInterface $orderItemCountMetricFactory
    ) {}

    public function __invoke(OrderPlacedEvent $event): void
    {
        // Error handling is automatic via DomainEventMessageHandler.
        // Subscribers are executed in async workers - failures are logged + emit metrics.
        // This ensures observability never breaks the main request (AP from CAP).
        $this->metricsEmitter->emitCollection(new MetricCollection(
            $this->ordersPlacedMetricFactory->create($event->paymentMethod()),
            $this->orderValueMetricFactory->create($event->totalAmount()),
            $this->orderItemCountMetricFactory->create($event->itemCount())
        ));
    }

    /**
     * @return array<class-string>
     */
    public function subscribedTo(): array
    {
        return [OrderPlacedEvent::class];
    }
}
```

### Series for Multiple Metrics

```text
orders_placed_total{endpoint="Order",operation="create",payment_method="credit_card"} 1
order_value{endpoint="Order",operation="create",payment_method="credit_card"} 299.99
order_item_count_total{endpoint="Order",operation="create",payment_method="credit_card"} 3
```

---

## Example: Conditional Metrics

For operations with different outcomes:

```php
<?php

declare(strict_types=1);

namespace App\Core\Auth\Application\CommandHandler;

use App\Core\Auth\Application\Command\LoginCommand;
final readonly class LoginCommandHandler
{
    public function __construct(
        private AuthServiceInterface $authService
    ) {}

    public function __invoke(LoginCommand $command): void
    {
        $result = $this->authService->authenticate(
            $command->username,
            $command->password
        );

        // Publish a domain event and emit metrics in a dedicated subscriber (best practice)

        if (!$result->isSuccess()) {
            throw new AuthenticationFailedException();
        }
    }
}
```

---

## Queries

After deploying, query your business metrics:

```promql
# Customers created in a day
sum(increase(customers_created_total[1d]))

# Orders by payment method
sum by (payment_method) (increase(orders_placed_total[1d]))
```

---

## Key Takeaways

1. **Inject `BusinessMetricsEmitterInterface`** in constructor
2. **Emit after successful operation** - metric represents completed business event
3. **Use PascalCase** for metric names
4. **Keep dimensions low cardinality** - no IDs, timestamps, or email addresses
5. **Test with `BusinessMetricsEmitterSpy`** to verify emission
6. **Focus on business value** - not infrastructure metrics

---

## What NOT to Include

Caddy already provides infrastructure metrics. Don't add:

- ❌ Operation duration/latency
- ❌ Error counters
- ❌ Request counts (use automatic `EndpointInvocations`)
- ❌ HTTP status codes
- ❌ Database query timing

These are infrastructure concerns handled by Caddy.

---

## Files Reference

- Interface: `src/Shared/Application/Observability/Emitter/BusinessMetricsEmitterInterface.php`
- Implementation: `src/Shared/Infrastructure/Observability/Emitter/PrometheusBusinessMetricsEmitter.php`
- Test spy: `tests/Unit/Shared/Infrastructure/Observability/BusinessMetricsEmitterSpy.php`
- Auto metrics: `src/Shared/Infrastructure/Observability/ApiEndpointBusinessMetricsSubscriber.php`
