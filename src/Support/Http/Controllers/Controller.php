<?php

declare(strict_types=1);

namespace Support\Http\Controllers;

use Domain\Users\Models\User;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Get the authenticated user for the request.
     */
    protected function authenticatedUser(Request $request): User
    {
        $authenticatedUser = $request->user();

        abort_unless($authenticatedUser instanceof User, 401);

        return $authenticatedUser;
    }
}
