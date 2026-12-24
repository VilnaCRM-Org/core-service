<?php

declare(strict_types=1);

namespace App\Tests\Behat\SecurityContext;

use App\Tests\Support\Security\AccessTokenFactory;
use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use TwentytwoLabs\BehatOpenApiExtension\Context\RestContext;

/**
 * Sends the requests of a scenario as an administrator, unless a step says otherwise.
 *
 * @psalm-suppress UnusedClass
 */
final class SecurityContext implements Context
{
    /** @psalm-suppress UndefinedClass */
    private RestContext $restContext;
    private string $authorization = '';

    /**
     * @BeforeScenario
     *
     * @psalm-suppress UndefinedClass
     */
    public function signInAsAdministrator(BeforeScenarioScope $scope): void
    {
        $this->restContext = $scope->getEnvironment()->getContext(RestContext::class);
        $this->iHaveATokenWithTheRole('ROLE_ADMIN');
    }

    /**
     * The client forgets its headers after each request.
     *
     * @BeforeStep
     *
     * @psalm-suppress UndefinedClass
     */
    public function addTheToken(): void
    {
        $this->restContext->iAddHeaderEqualTo('Authorization', $this->authorization);
    }

    /**
     * @Given I have a token with the role :role
     */
    public function iHaveATokenWithTheRole(string $role): void
    {
        $this->authorization = 'Bearer ' . (new AccessTokenFactory())->create($role);
    }

    /**
     * @Given I have no token
     */
    public function iHaveNoToken(): void
    {
        $this->authorization = '';
    }
}
