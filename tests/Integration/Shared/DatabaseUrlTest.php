<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DatabaseUrlTest extends KernelTestCase
{
    private string $originalUrl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalUrl = $_SERVER['DATABASE_URL'];
    }

    protected function tearDown(): void
    {
        $this->useUrl($this->originalUrl);

        parent::tearDown();
    }

    /**
     * A URL escapes special characters with "%". They must not be read as the
     * "%parameter%" syntax of the container.
     */
    public function testAPasswordMayContainEscapedCharacters(): void
    {
        $this->useUrl('postgresql://core:p%40ss%2Fx@database:5432/core?serverVersion=19');

        $parameters = self::getContainer()
            ->get('doctrine.dbal.default_connection')
            ->getParams();

        self::assertSame('p@ss/x', $parameters['password']);
    }

    private function useUrl(string $url): void
    {
        $_SERVER['DATABASE_URL'] = $url;
        $_ENV['DATABASE_URL'] = $url;
    }
}
