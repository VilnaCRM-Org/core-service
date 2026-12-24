<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Tenant;

use App\Shared\Application\Exception\TenantNotResolvedException;
use App\Shared\Domain\Exception\InvalidTenantIdException;
use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\Bus\Event\Tenant\TenantMiddleware;
use App\Shared\Infrastructure\Bus\Event\Tenant\TenantStamp;
use App\Shared\Infrastructure\Resolver\ScopedTenantIdResolver;
use App\Tests\Support\TestTenant;
use App\Tests\Unit\Shared\Infrastructure\TenantFilterTestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\StackMiddleware;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

final class TenantMiddlewareTest extends TenantFilterTestCase
{
    private const string OTHER_TENANT = '01JKX8XGHVDZ46MWYMZT94YER4';
    private const string OTHER_UUID = '0194fa8e-c23b-6fc8-6a73-d4fe924f3b04';

    private ScopedTenantIdResolver $scopedResolver;
    private TenantMiddleware $middleware;
    private ?string $tenantInHandler = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scopedResolver = new ScopedTenantIdResolver($this->tenantIdResolver);
        $this->middleware = new TenantMiddleware(
            $this->scopedResolver,
            $this->activator($this->scopedResolver),
            $this->entityManager
        );
    }

    public function testStampsASentMessageWithTheCurrentTenant(): void
    {
        $this->resolveTestTenant();

        $envelope = $this->middleware->handle(new Envelope(new stdClass()), $this->stack());

        $this->assertSame(
            TestTenant::ID,
            $envelope->last(TenantStamp::class)?->getTenantId()
        );
    }

    public function testKeepsTheTenantOfAMessageThatIsSentAgain(): void
    {
        $this->resolveTestTenant();
        $message = new Envelope(new stdClass(), [new TenantStamp(self::OTHER_TENANT)]);

        $envelope = $this->middleware->handle($message, $this->stack());

        $this->assertCount(1, $envelope->all(TenantStamp::class));
        $this->assertSame(
            self::OTHER_TENANT,
            $envelope->last(TenantStamp::class)?->getTenantId()
        );
    }

    public function testDoesNotSendAMessageWithoutATenant(): void
    {
        $this->withoutTenant();

        $this->expectException(TenantNotResolvedException::class);

        $this->middleware->handle(new Envelope(new stdClass()), $this->stack());
    }

    public function testHandlesAReceivedMessageAsItsTenant(): void
    {
        $this->resolveTestTenant();

        $this->middleware->handle($this->received(self::OTHER_TENANT), $this->stack());

        $this->assertSame(self::OTHER_UUID, $this->tenantInHandler);
        $this->assertSame(self::TENANT_UUID, $this->activeTenant());
        $this->assertSame(TestTenant::ID, (string) $this->scopedResolver->resolve());
    }

    public function testAMessageInsideAnotherOneKeepsTheOuterTenant(): void
    {
        $this->withoutTenant();
        $this->scopedResolver->enter(new TenantId(TestTenant::ID));

        $this->middleware->handle($this->received(self::OTHER_TENANT), $this->stack());

        $this->assertSame(self::OTHER_UUID, $this->tenantInHandler);
        $this->assertSame(self::TENANT_UUID, $this->activeTenant());
    }

    public function testHandlesAMessageWithoutAStampAsTheConfiguredTenant(): void
    {
        $this->resolveTestTenant();

        $this->middleware->handle($this->received(), $this->stack());

        $this->assertSame(self::TENANT_UUID, $this->tenantInHandler);
    }

    public function testLeavesTheTenantWhenTheHandlerFails(): void
    {
        $this->withoutTenant();

        try {
            $this->middleware->handle(
                $this->received(self::OTHER_TENANT),
                $this->stack(new RuntimeException('handler failed'))
            );
            $this->fail('The failure must reach the worker.');
        } catch (RuntimeException $exception) {
            $this->assertSame('handler failed', $exception->getMessage());
        }

        $this->assertSame(self::OTHER_UUID, $this->tenantInHandler);
        $this->assertNull($this->activeTenant());
    }

    public function testRefusesAMessageWithoutAnyTenant(): void
    {
        $this->withoutTenant();

        $this->expectException(TenantNotResolvedException::class);

        $this->middleware->handle($this->received(), $this->stack());
    }

    public function testRefusesAMalformedStamp(): void
    {
        $this->expectException(InvalidTenantIdException::class);

        $this->middleware->handle($this->received('nope'), $this->stack());
    }

    private function withoutTenant(): void
    {
        $this->tenantIdResolver->method('resolve')
            ->willThrowException(new TenantNotResolvedException());
    }

    private function received(?string $tenantId = null): Envelope
    {
        $envelope = new Envelope(new stdClass(), [new ReceivedStamp('async')]);

        return $tenantId === null
            ? $envelope
            : $envelope->with(new TenantStamp($tenantId));
    }

    private function stack(?RuntimeException $failure = null): StackInterface
    {
        $handler = $this->createMock(MiddlewareInterface::class);
        $handler->method('handle')->willReturnCallback(
            function (Envelope $envelope) use ($failure): Envelope {
                $this->tenantInHandler = $this->activeTenant();

                return $failure === null ? $envelope : throw $failure;
            }
        );

        // The stack skips its first entry, the middleware that runs already.
        return new StackMiddleware([$this->middleware, $handler]);
    }
}
