<?php

declare(strict_types=1);

namespace Domain\Users\Actions;

use Domain\Users\Models\User;

class UpdateUserPasswordAction
{
    /**
     * Update the user's password.
     */
    public function execute(User $user, string $password): void
    {
        $user->forceFill([
            'password' => $password,
        ])->save();
    }
}
