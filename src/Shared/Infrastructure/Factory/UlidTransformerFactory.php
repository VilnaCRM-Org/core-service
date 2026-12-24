<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Factory;

use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;

final class UlidTransformerFactory
{
    public function create(): UlidTransformer
    {
        return new UlidTransformer(new UlidFactory(), new UlidValidator());
    }
}
