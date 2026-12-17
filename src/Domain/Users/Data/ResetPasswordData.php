<?php

declare(strict_types=1);

namespace Domain\Users\Data;

use Illuminate\Validation\Rules\Password;
use Spatie\LaravelData\Data;

class ResetPasswordData extends Data
{
    public function __construct(
        public string $password,
    ) {}

    /**
     * Get the validation rules used to validate password resets.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ];
    }
}
