<?php

use Domain\Users\Actions\UpdateUserProfileAction;
use Domain\Users\Data\ProfileUpdateData;
use Domain\Users\Models\User;

it('resets email verification when the email changes', function (): void {
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    $data = ProfileUpdateData::from([
        'name' => $user->name,
        'email' => 'new-email@example.com',
    ]);

    resolve(UpdateUserProfileAction::class)->execute($user, $data);

    expect($user->refresh()->email_verified_at)->toBeNull()
        ->and($user->refresh()->email)->toBe('new-email@example.com');
});

it('keeps email verification when the email stays the same', function (): void {
    $user = User::factory()->create([
        'email_verified_at' => now(),
    ]);

    $data = ProfileUpdateData::from([
        'name' => 'New Name',
        'email' => $user->email,
    ]);

    resolve(UpdateUserProfileAction::class)->execute($user, $data);

    expect($user->refresh()->email_verified_at)->not->toBeNull()
        ->and($user->refresh()->name)->toBe('New Name');
});
