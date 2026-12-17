<?php

declare(strict_types=1);

namespace Domain\Users\Actions;

use Domain\Users\Models\User;

class DeleteUserAction
{
    /**
     * Delete the user's account.
     */
    public function execute(User $user): void
    {
        $user->delete();
    }
}
