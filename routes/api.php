<?php

use App\Http\Controllers\Api\AdminSocietyController;
use App\Http\Controllers\Api\SocietyController;
use App\Http\Controllers\Api\SuperAdminController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PasswordController;

// Auth routes (public)
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

// Public password reset routes
Route::post('/auth/password/forgot', [PasswordController::class, 'forgot']);
Route::post('/auth/password/reset', [PasswordController::class, 'resetWithOtp']);

// Public/General
Route::get('/societies/recommended', [SocietyController::class, 'recommended']);
Route::get('/societies/public', [SocietyController::class, 'publicSocieties']);

// Protected route (requires auth)
Route::middleware('auth:sanctum')->group(function () {
    // Existing auth routes...
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
    Route::get('/auth/me', [ProfileController::class, 'me']);           // Updated
    Route::patch('/auth/profile', [ProfileController::class, 'update']); // New
    Route::delete('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/societies/my-active', [SocietyController::class, 'myActiveSocieties']);
    Route::get('/societies/{id}', [SocietyController::class, 'show']);
    Route::post('/societies', [SocietyController::class, 'create']);
    Route::post('/societies/{id}/join', [SocietyController::class, 'join']);
    Route::get('/societies/invites/pending', [SocietyController::class, 'pendingInvites'])->name('api.societies.accept-invite');
    Route::post('/societies/{id}/accept-invite', [SocietyController::class, 'acceptInvite']);
    Route::post('/societies/{id}/reject-invite', [SocietyController::class, 'rejectInvite']);

    Route::post('/societies/{id}/invite-co-founder', [SocietyController::class, 'inviteCoFounder']);
    Route::post('/societies/{id}/accept-co-founder', [SocietyController::class, 'acceptCoFounder']);

    Route::post('/societies/{id}/contributions', [SocietyController::class, 'logContribution']);
    Route::get('/societies/{id}/ledger', [SocietyController::class, 'personalLedger']);
    Route::get('/societies/{id}/rotation', [SocietyController::class, 'rotationQueue']);
    Route::post('/societies/{id}/payouts/request', [SocietyController::class, 'requestPayout']);
    Route::get('/societies/{id}/penalties', [SocietyController::class, 'myPenalties']);
    Route::get('/societies/{id}/next-due', [SocietyController::class, 'nextDueDate']);

    // Admin routes (add middleware to check if user is executive for the society)
    Route::middleware('executive')->prefix('admin')->group(function () {
        Route::post('/societies/{id}/avatar', [SocietyController::class, 'updateAvatar']);
        Route::get('/societies/{id}/members', [AdminSocietyController::class, 'members']);
        Route::post('/societies/{id}/members', [AdminSocietyController::class, 'addMember']);
        Route::delete('/societies/{id}/members/{userId}', [AdminSocietyController::class, 'removeMember']);
        Route::patch('/societies/{id}/settings', [AdminSocietyController::class, 'updateSettings']);
        Route::get('/societies/{id}/requests', [AdminSocietyController::class, 'requests']);
        Route::post('/societies/{id}/requests/approve', [AdminSocietyController::class, 'approveRequest']);
        Route::get('/societies/{id}/full-ledger', [AdminSocietyController::class, 'fullLedger']);
        Route::patch('/societies/{id}/rotation', [AdminSocietyController::class, 'adjustRotation']);
        Route::patch('/societies/{id}/visibility', [AdminSocietyController::class, 'toggleVisibility']);
        Route::post('/societies/{id}/documents', [SocietyController::class, 'uploadDocument']);
        Route::get('/societies/{id}/documents', [SocietyController::class, 'listDocuments']);

        Route::post('/societies/{id}/penalties/{penaltyId}/waive', [AdminSocietyController::class, 'waivePenalty']);
    });

    Route::middleware('superadmin')->prefix('super')->group(function () {

        Route::get('/societies', [SuperAdminController::class, 'societies']);
        Route::get('/societies/{id}', [SuperAdminController::class, 'societyDetail']);
        Route::post('/societies/{id}/verify', [SuperAdminController::class, 'verifySociety']);
        Route::patch('/societies/{id}/feature', [SuperAdminController::class, 'toggleFeature']);
        Route::get('/dashboard', [SuperAdminController::class, 'dashboard']);
        Route::get('/users', [SuperAdminController::class, 'users']);
    });
});

