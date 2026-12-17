<?php

declare(strict_types=1);

namespace Domain\Users\Data;

use Illuminate\Validation\Rules\Password;
use Spatie\LaravelData\Data;

class PasswordUpdateData extends Data
{
    public function __construct(
        public string $current_password,
        public string $password,
    ) {}

    /**
     * Get the validation rules used to validate password updates.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ];
    }
}
