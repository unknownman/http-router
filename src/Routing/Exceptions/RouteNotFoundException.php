<?php

declare(strict_types=1);

namespace App\Routing\Exceptions;

class RouteNotFoundException extends \RuntimeException
{
    public function __construct(string $path)
    {
        parent::__construct(sprintf('Route "%s" was not found.', $path));
    }
}
