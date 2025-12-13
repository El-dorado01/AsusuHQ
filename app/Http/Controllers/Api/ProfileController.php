<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    // GET /api/auth/me - Return authenticated user with profile
    public function me(Request $request)
    {
        $user = $request->user()->load('profile');

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'email_verified_at' => $user->email_verified_at,
                'phone_verified_at' => $user->phone_verified_at,
                'created_at' => $user->created_at,
                'profile' => $user->profile ? [
                    'bio' => $user->profile->bio,
                    'avatar' => $user->profile->avatar_url, // Using accessor
                    'birth_date' => $user->profile->birth_date,
                    'gender' => $user->profile->gender,
                    'location' => $user->profile->location,
                    'website' => $user->profile->website,
                    'occupation' => $user->profile->occupation,
                    'twitter' => $user->profile->twitter,
                    'github' => $user->profile->github,
                    'linkedin' => $user->profile->linkedin,
                ] : null,
            ],
        ]);
    }

    // PATCH /api/auth/profile - Update profile
    public function update(Request $request)
    {
        $user = $request->user();
        $profile = $user->profile ?? $user->profile()->create(['user_id' => $user->id]);

        $validated = $request->validate([
            'bio' => ['nullable', 'string', 'max:500'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'string', 'in:male,female,other,prefer-not-to-say'],
            'location' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'twitter' => ['nullable', 'string', 'max:255'],
            'github' => ['nullable', 'string', 'max:255'],
            'linkedin' => ['nullable', 'string', 'max:255'],
            'avatar' => [
                'nullable',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'max:2048', // 2MB max
            ],
        ]);

        // Handle avatar upload
        if ($request->hasFile('avatar')) {
            // Delete old avatar if exists
            if ($profile->avatar) {
                Storage::disk('public')->delete($profile->avatar);
            }

            $path = $request->file('avatar')->store('avatars', 'public');
            $validated['avatar'] = $path;
        }

        $profile->update($validated);

        return response()->json([
            'message' => 'Profile updated successfully',
            'profile' => [
                'bio' => $profile->bio,
                'avatar' => $profile->avatar_url,
                'birth_date' => $profile->birth_date,
                'gender' => $profile->gender,
                'location' => $profile->location,
                'website' => $profile->website,
                'occupation' => $profile->occupation,
                'twitter' => $profile->twitter,
                'github' => $profile->github,
                'linkedin' => $profile->linkedin,
            ],
        ]);
    }
}
