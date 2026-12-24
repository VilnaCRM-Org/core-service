<?php

declare(strict_types=1);

use App\Tests\Support\Security\AccessTokenFactory;
use Symfony\Component\Dotenv\Dotenv;

// The unit tests run without the local stack and its key pair, and need no token.
(new Dotenv())->populate([
    'TEST_ACCESS_TOKEN' => is_file(dirname(__DIR__).'/.jwt/private.pem')
        ? (new AccessTokenFactory())->create('ROLE_ADMIN')
        : '',
], true);
