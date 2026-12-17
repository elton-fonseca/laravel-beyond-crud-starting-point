<?php

declare(strict_types=1);

namespace App\Admin\Users\Adapters;

use Domain\Users\Actions\UpdateUserPasswordAction;
use Domain\Users\Data\ResetPasswordData;
use Domain\Users\Models\User;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    public function __construct(
        private readonly UpdateUserPasswordAction $updateUserPasswordAction,
    ) {}

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        $this->updateUserPasswordAction->execute(
            $user,
            ResetPasswordData::validateAndCreate($input)->password,
        );
    }
}
