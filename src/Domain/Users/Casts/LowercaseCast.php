<?php

declare(strict_types=1);

namespace Domain\Users\Casts;

use Illuminate\Support\Str;
use Spatie\LaravelData\Casts\Cast;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Creation\CreationContext;
use Spatie\LaravelData\Support\DataProperty;

class LowercaseCast implements Cast
{
    /**
     * Cast the given value to lowercase.
     *
     * Mirrors the profile form request: usernames are only lowercased when
     * `fortify.lowercase_usernames` is enabled, so the stored email always
     * matches the value that was validated.
     *
     * @param  array<string, mixed>  $properties
     * @param  CreationContext<Data>  $context
     */
    public function cast(DataProperty $property, mixed $value, array $properties, CreationContext $context): mixed
    {
        if (! is_string($value) || ! config('fortify.lowercase_usernames')) {
            return $value;
        }

        return Str::lower($value);
    }
}
