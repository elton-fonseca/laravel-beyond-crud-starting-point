<?php

declare(strict_types=1);

namespace Domain\Users\Actions;

use Domain\Users\Data\NewUserData;
use Domain\Users\Models\User;

class CreateUserAction
{
    /**
     * Create a new user account.
     */
    public function execute(NewUserData $data): User
    {
        return User::create([
            'name' => $data->name,
            'email' => $data->email,
            'password' => $data->password,
        ]);
    }
}
