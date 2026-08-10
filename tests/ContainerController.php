<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\Request;

final class ContainerController
{
    private string $source;

    public function __construct(string $source = 'reflection')
    {
        $this->source = $source;
    }

    public function show(Request $request, string $id): string
    {
        return sprintf('%s %s', $this->source, $id);
    }
}
