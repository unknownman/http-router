<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\Request;

final class UserController
{
    public function show(Request $request, string $id): string
    {
        return sprintf('User %s', $id);
    }
}
