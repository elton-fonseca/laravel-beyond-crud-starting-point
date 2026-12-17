<?php

declare(strict_types=1);

namespace Domain\Users\Data;

use Domain\Users\Casts\LowercaseCast;
use Domain\Users\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Data;

class ProfileUpdateData extends Data
{
    public function __construct(
        public string $name,

        #[WithCast(LowercaseCast::class)]
        public string $email,
    ) {}

    /**
     * Normalize the email before validation, mirroring the profile form request.
     */
    public static function withValidator(Validator $validator): void
    {
        $email = $validator->getValue('email');

        if (config('fortify.lowercase_usernames') && is_string($email)) {
            $validator->setValue('email', Str::lower($email));
        }
    }

    /**
     * Get the validation rules used to validate profile updates.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $userId = auth()->id();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                $userId === null
                    ? Rule::unique(User::class)
                    : Rule::unique(User::class)->ignore($userId),
            ],
        ];
    }
}
