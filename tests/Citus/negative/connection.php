<?php

declare(strict_types=1);

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

$parser = new DsnParser(['postgresql' => 'pdo_pgsql']);

return DriverManager::getConnection($parser->parse((string) getenv('DATABASE_URL')));
