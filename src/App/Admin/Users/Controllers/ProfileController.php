<?php

declare(strict_types=1);

namespace App\Admin\Users\Controllers;

use Domain\Users\Actions\DeleteUserAction;
use Domain\Users\Actions\UpdateUserProfileAction;
use Domain\Users\Data\ProfileDeleteData;
use Domain\Users\Data\ProfileUpdateData;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Support\Http\Controllers\Controller;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('admin/users/settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateData $data, UpdateUserProfileAction $updateUserProfile, Request $request): RedirectResponse
    {
        $updateUserProfile->execute($this->authenticatedUser($request), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteData $data, DeleteUserAction $deleteUser, Request $request): RedirectResponse
    {
        $user = $this->authenticatedUser($request);

        Auth::logout();

        $deleteUser->execute($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
