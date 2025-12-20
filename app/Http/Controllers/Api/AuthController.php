<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users'],
            'phone' => ['nullable', 'string', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', 'min:8'], // 'confirmed' checks password_confirmation
        ]);

        // Ensure at least email or phone is provided
        if (!$request->email && !$request->phone) {
            throw ValidationException::withMessages([
                'email' => 'Either email or phone is required.',
            ]);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
        ]);

        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'credential' => ['required', 'string'], // This will be email or phone
            'password' => ['required', 'string'],
        ]);

        // Attempt login with email or phone
        $user = User::where('email', $request->credential)
                    ->orWhere('phone', $request->credential)
                    ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages(['credential' => 'Invalid credentials.']);
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ]);
    }

    public function me(Request $request)
    {
        return response()->json($request->user());
    }

    public function logout(Request $request)
    {
        // Revoke all tokens for the authenticated user
        // This logs the user out from all devices/sessions
        // $request->user()->tokens()->delete();

        // Alternative options (uncomment one if preferred):
        // 1. Revoke only the current token (single device logout):
        $request->user()->currentAccessToken()->delete;

        // 2. Revoke specific tokens by name or ID if you manage multiple:
        // $request->user()->tokens()->where('name', 'api-token')->delete();

        return response()->json([
            'message' => 'Successfully logged out',
        ]);
    }
}