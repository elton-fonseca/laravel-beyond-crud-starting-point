<?php

declare(strict_types=1);

namespace Domain\Users\Actions;

use Domain\Users\Data\ProfileUpdateData;
use Domain\Users\Models\User;

class UpdateUserProfileAction
{
    /**
     * Update the user's profile information.
     *
     * Changing the email address resets its verification, so the user must confirm it again.
     */
    public function execute(User $user, ProfileUpdateData $data): User
    {
        $user->fill([
            'name' => $data->name,
            'email' => $data->email,
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return $user;
    }
}
