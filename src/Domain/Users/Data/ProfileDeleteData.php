<?php

declare(strict_types=1);

namespace Domain\Users\Data;

use Spatie\LaravelData\Data;

class ProfileDeleteData extends Data
{
    public function __construct(
        public string $password,
    ) {}

    /**
     * Get the validation rules used to validate profile deletion.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'password' => ['required', 'string', 'current_password'],
        ];
    }
}
