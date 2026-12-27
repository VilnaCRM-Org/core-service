<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FeatureFlagTest extends KernelTestCase
{
    private ?string $url = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->url = $_ENV['FEATURE_FLAGS_URL'] ?? null;
    }

    protected function tearDown(): void
    {
        unset($_ENV['FEATURE_FLAGS_URL']);
        if ($this->url !== null) {
            $_ENV['FEATURE_FLAGS_URL'] = $this->url;
        }

        parent::tearDown();
    }

    public function testAFlagIsOffWithoutARelay(): void
    {
        $_ENV['FEATURE_FLAGS_URL'] = '';

        self::assertFalse(self::getContainer()->get('app.test.feature_flags')->isEnabled('core-service.a', '1'));
    }

    public function testARelayThatNeverAnswersCostsLittleTime(): void
    {
        // It takes the connection, and nobody reads from it.
        $relay = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($relay);
        $_ENV['FEATURE_FLAGS_URL'] = 'http://' . stream_socket_get_name($relay, false);

        $flags = self::getContainer()->get('app.test.feature_flags');
        $start = hrtime(true);
        $enabled = $flags->isEnabled('core-service.a', '1');
        $seconds = (hrtime(true) - $start) / 1e9;
        fclose($relay);

        self::assertFalse($enabled);
        self::assertGreaterThan(0.05, $seconds, 'The address of the relay must be asked.');
        self::assertLessThan(1.0, $seconds);
    }
}
