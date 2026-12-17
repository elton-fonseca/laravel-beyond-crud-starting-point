<?php

declare(strict_types=1);

namespace App\Admin\Users\Adapters;

use Domain\Users\Actions\CreateUserAction;
use Domain\Users\Data\NewUserData;
use Domain\Users\Models\User;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    public function __construct(
        private readonly CreateUserAction $createUserAction,
    ) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        return $this->createUserAction->execute(
            NewUserData::validateAndCreate($input),
        );
    }
}
