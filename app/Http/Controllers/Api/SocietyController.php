<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Society;
use App\Models\SocietyDocument;
 use App\Models\SocietyLedger;
 use App\Models\SocietyRequest;
use App\Models\SocietySettings;
 use App\Models\User;
use App\Notifications\CoFounderAcceptedNotification;
 use Carbon\Carbon;
 use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
 use App\Notifications\CoFounderInvitationNotification;
 use App\Rules\ExactAmount;


class SocietyController extends Controller
{
    private function ensureSocietyVerified(Society $society)
    {
        if (!$society->verified) {
            return response()->json([
                'message' => 'This society is not active. Contributions and payouts are disabled until co-founder verification is complete.'
            ], 403);
        }
        return null;
    }

    private function calculateNextDue(SocietySettings $settings)
    {
        $now = Carbon::now();
        $frequency = $settings->frequency;
        $nextDue = match ($frequency) {
            'weekly' => $now->copy()->addWeek()->endOfWeek(),
            'monthly' => $now->copy()->addMonth()->endOfMonth(),
            'quarterly' => $now->copy()->addQuarter()->endOfQuarter(),
            default => $now->copy()->addMonth()->endOfMonth(),
        };
        return [
            'date' => $nextDue->format('Y-m-d'),
            'days_until' => $now->diffInDays($nextDue),
        ];
    }

    public function recommended()
    {
        $query = Society::where('is_public', true)
            ->where('verified', true)
            ->where('featured', true)
            ->orWhereRaw('1 = 1');

        return response()->json($query->inRandomOrder()->paginate(4));
    }

    public function publicSocieties(Request $request)
    {
        $query = Society::where('is_public', true)->where('verified', true);

        if ($request->search) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        return response()->json($query->paginate(4));
    }

    public function myActiveSocieties(Request $request)
    {
        $user = $request->user();

        // Get all societies where user is active (including founder/co-founder roles)
        $activeSocieties = $user->societies()
            ->wherePivot('status', 'active')
            ->with(['settings', 'founder:id,name', 'coFounder:id,name'])
            ->withCount('members as total_members') // Optional: count active members
            ->get()
            ->map(function ($society) use ($user) {
                // Get user's role in this society
                $membership = $society->pivot;
                $role = $membership->role; // 'member' or 'executive'

                // Determine if user is founder or co-founder
                $isFounder = $society->founder_id === $user->id;
                $isCoFounder = $society->co_founder_id === $user->id;

                if ($isFounder || $isCoFounder) {
                    $role = $isFounder ? 'founder' : 'co-founder';
                }

                return [
                    'id' => $society->id,
                    'name' => $society->name,
                    'description' => $society->description,
                    'avatar_url' => $society->avatar_url,
                    'is_public' => $society->is_public,
                    'verified' => $society->verified,
                    'role' => $role, // founder, co-founder, executive, or member
                    'total_members' => $society->total_members ?? $society->members()->wherePivot('status', 'active')->count(),
                    'settings' => $society->settings ? [
                        'contribution_amount' => $society->settings->contribution_amount,
                        'frequency' => $society->settings->frequency,
                        'payout_cycle' => $society->settings->payout_cycle,
                        'late_fee' => $society->settings->late_fee,
                        'rotation_queue' => $society->settings->rotation_queue,
                    ] : null,
                    'founder' => $society->founder ? $society->founder->only('id', 'name') : null,
                    'co_founder' => $society->coFounder ? $society->coFounder->only('id', 'name') : null,
                    'joined_at' => $membership->created_at,
                    'next_due' => $this->calculateNextDue($society->settings),
                ];
            });

        return response()->json([
            'active_societies' => $activeSocieties,
            'total' => $activeSocieties->count(),
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = $request->user(); // May be null if not authenticated

        // Load society with settings and founder/co-founder (including their profiles for avatars)
        $society = Society::with([
                'settings',
                'founder:id,name,email', 
                'founder.profile',           // ← Load founder profile for avatar_url
                'coFounder:id,name,email',
                'coFounder.profile',         // ← Load co-founder profile for avatar_url
            ])
            ->withCount(['members as total_members' => function ($query) {
                $query->where('status', 'active');
            }])
            ->findOrFail($id);

        // Get up to 5 active members
        $activeMembers = $society->members()
            ->wherePivot('status', 'active')
            ->limit(5)
            ->inRandomOrder()
            ->get();

        // Load their profiles for avatar_url
        if ($activeMembers->isNotEmpty()) {
            $activeMembers->load('profile');
        }

        // Default values
        $role = 'viewer';
        $isMember = false;
        $canManage = false;
        $membershipStatus = 'none';
        $canJoin = $society->is_public;

        if ($user) {
            $membership = $user->societies()
                ->where('societies.id', $id)
                ->first();

            $isMember = $membership !== null;

            if ($isMember) {
                if ($society->founder_id === $user->id) {
                    $role = 'founder';
                } elseif ($society->co_founder_id === $user->id) {
                    $role = 'co-founder';
                } elseif ($membership->pivot->role === 'executive') {
                    $role = 'executive';
                } else {
                    $role = 'member';
                }

                $membershipStatus = $membership->pivot->status === 'pending' ? 'pending' : 'active';
            }

            $canManage = in_array($role, ['founder', 'co-founder', 'executive']);
            $canJoin = !$isMember && $society->is_public;
        }

        // Private society check
        if (!$society->is_public && !$isMember) {
            return response()->json([
                'message' => 'This society is private. You must be invited to view it.'
            ], 403);
        }

        return response()->json([
            'society' => [
                'id' => $society->id,
                'name' => $society->name,
                'description' => $society->description,
                'avatar_url' => $society->avatar_url,
                'is_public' => $society->is_public,
                'verified' => $society->verified,
                'total_members' => $society->total_members,
                'created_at' => $society->created_at,

                // Founder with avatar
                'founder' => $society->founder ? [
                    'id' => $society->founder->id,
                    'name' => $society->founder->name,
                    'email' => $society->founder->email,
                    'avatar_url' => $society->founder->profile?->avatar_url,
                ] : null,

                // Co-founder with avatar
                'co_founder' => $society->coFounder ? [
                    'id' => $society->coFounder->id,
                    'name' => $society->coFounder->name,
                    'email' => $society->coFounder->email,
                    'avatar_url' => $society->coFounder->profile?->avatar_url,
                ] : null,

                'settings' => $society->settings ? [
                    'contribution_amount' => $society->settings->contribution_amount,
                    'frequency' => $society->settings->frequency,
                    'payout_cycle' => $society->settings->payout_cycle,
                    'late_fee' => $society->settings->late_fee,
                    'rotation_queue' => $society->settings->rotation_queue,
                ] : null,

                'user_role' => $role,
                'membership_status' => $membershipStatus,
                'can_manage' => $canManage,
                'can_join' => $canJoin,

                // Active members with avatars
                'active_members' => $activeMembers->map(function ($member) {
                    return [
                        'id' => $member->id,
                        'name' => $member->name,
                        'avatar_url' => $member->profile?->avatar_url,
                    ];
                })->toArray(),
            ]
        ]);
    }

    // In SocietyController@create
    public function create(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|unique:societies',
            'description' => 'nullable|string',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'co_founder_email' => 'nullable|email|different:email', // Optional at creation
        ]);

        $avatarPath = null;
        if ($request->hasFile('avatar')) {
            $avatarPath = $request->file('avatar')->store('societies', 'public');
        }

        $society = Society::create([
            'name' => $validated['name'],
            'description' => $validated['description'],
            'founder_id' => $request->user()->id,
            'avatar' => $avatarPath,
            'is_public' => false, // Start private until co-founder joins
        ]);

        $society->settings()->create([]);
        $society->members()->attach($request->user()->id, ['role' => 'executive']);

        $response = [
            'society' => $society->load('settings'),
            'message' => 'Society created successfully!',
            'requires_co_founder' => true,
        ];

        // If co-founder email provided at creation, invite immediately
        if ($request->filled('co_founder_email')) {
            $this->inviteCoFounder($request, $society->id, $request->co_founder_email);
            $response['message'] .= ' Co-founder invitation sent.';
            $response['co_founder_invited'] = true;
        }

        return response()->json($response, 201);
    }

    public function inviteCoFounder(Request $request, $id, $email = null)
    {
        $society = Society::findOrFail($id);
        $founder = $request->user();

        // Only founder can invite co-founder
        if ($society->founder_id !== $founder->id) {
            return response()->json(['message' => 'Only the founder can invite a co-founder.'], 403);
        }

        // Prevent re-inviting if already has co-founder
        if ($society->co_founder_id) {
            return response()->json(['message' => 'This society already has a co-founder.'], 400);
        }

        $email = $email ?? $request->validate(['email' => 'required|email'])['email'];
        $coFounder = User::where('email', $email)->first();

        if (!$coFounder) {
            return response()->json([
                'message' => 'User not found. They must register first before accepting the co-founder role.'
            ], 404);
        }

        // Prevent self-invite or duplicate
        if ($coFounder->id === $founder->id) {
            return response()->json(['message' => 'You cannot invite yourself as co-founder.'], 400);
        }

        if ($society->members()->where('user_id', $coFounder->id)->exists()) {
            return response()->json(['message' => 'This user is already a member.'], 400);
        }

        // Add as pending member
        $society->members()->attach($coFounder->id, [
            'role' => 'executive',
            'status' => 'pending_co_founder' // Special status
        ]);

        // Send invitation
        $coFounder->notify(new CoFounderInvitationNotification($society, $founder));

        return response()->json([
            'message' => 'Co-founder invitation sent successfully!',
            'invited_user' => $coFounder->only('name', 'email'),
        ]);
    }

    public function acceptCoFounder(Request $request, $id)
    {
        $user = $request->user();
        $society = Society::findOrFail($id);

        $membership = $society->members()
            ->where('user_id', $user->id)
            ->wherePivot('status', 'pending_co_founder')
            ->first();

        if (!$membership) {
            return response()->json(['message' => 'No co-founder invitation found.'], 404);
        }

        // Update society and membership
        $society->update([
            'co_founder_id' => $user->id,
            'verified' => true, // Auto-verify once co-founder accepts
            'is_public' => true, // Or keep private — your choice
        ]);

        $society->members()->updateExistingPivot($user->id, [
            'status' => 'active',
            'role' => 'executive',
        ]);

        // Notify founder
        $society->founder->notify(new CoFounderAcceptedNotification($society, $user));

        return response()->json([
            'message' => 'You are now the co-founder! The society is now active and verified.',
            'society' => $society->fresh(['settings', 'founder', 'coFounder']),
        ]);
    }

    public function join(Request $request, $id)
    {
        $user = $request->user();
        $society = Society::findOrFail($id);

        if ($society->is_public) {
            $society->members()->attach($user->id, ['role' => 'member', 'status' => 'active']);
            return response()->json(['message' => 'Joined successfully!']);
        } else {
            SocietyRequest::create([
                'society_id' => $id,
                'user_id' => $user->id,
                'type' => 'join',
            ]);
            return response()->json(['message' => 'Join request sent!']);
        }
    }

    public function acceptInvite(Request $request, $id)
    {
        $user = $request->user();
        $society = Society::findOrFail($id);

        // Check if the user has a pending membership
        $membership = DB::table('society_members')
            ->where('society_id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$membership) {
            return response()->json([
                'message' => 'No invitation found for this society.'
            ], 404);
        }

        if ($membership->status === 'active') {
            return response()->json([
                'message' => 'You are already an active member of this society.'
            ], 200);
        }

        if ($membership->status === 'pending') {
            // Update status to active
            DB::table('society_members')
                ->where('society_id', $id)
                ->where('user_id', $user->id)
                ->update([
                    'status' => 'active',
                    'updated_at' => now(),
                ]);

            return response()->json([
                'message' => 'Invitation accepted successfully! Welcome to ' . $society->name . ' 🎉',
                'society' => [
                    'id' => $society->id,
                    'name' => $society->name,
                    'description' => $society->description,
                    'avatar_url' => $society->avatar_url,
                    'is_public' => $society->is_public,
                ]
            ]);
        }

        // If status is 'removed' or anything else
        return response()->json([
            'message' => 'Your invitation is no longer valid.'
        ], 403);
    }

    public function rejectInvite(Request $request, $id)
    {
        $user = $request->user();
        $society = Society::findOrFail($id);

        // Check current membership status
        $membership = $user->societies()
            ->where('societies.id', $id)
            ->wherePivot('status', 'pending')
            ->first();

        if (!$membership) {
            return response()->json([
                'message' => 'No pending invitation found for this society.'
            ], 404);
        }

        // Remove the pending membership
        $user->societies()->detach($society->id);

        // Optional: Notify executives that the invite was rejected
        $this->notifyInviteRejected($society, $user);

        return response()->json([
            'message' => 'Invitation rejected successfully.',
            'society' => [
                'id' => $society->id,
                'name' => $society->name,
            ]
        ]);
    }

    // Helper method to notify executives
    protected function notifyInviteRejected(Society $society, User $rejectedUser)
    {
        $notification = new \App\Notifications\SocietyInvitationRejectedNotification($society, $rejectedUser);

        $executives = $society->members()
            ->wherePivot('role', 'executive')
            ->get();

        foreach ($executives as $executive) {
            $executive->notify($notification);
        }
    }

    public function pendingInvites(Request $request)
    {
        $user = $request->user();

        // Get all societies where the user has a pending membership
        // $pendingSocieties = Society::whereHas('members', function ($query) use ($user) {
        //     $query->where('user_id', $user->id)
        //         ->where('status', 'pending');
        // })
        // ->with(['founder' => function ($query) {
        //     $query->select('id', 'name', 'email');
        // }])
        // ->withPivot('created_at as invited_at') // Optional: when invited
        // ->select([
        //     'id',
        //     'name',
        //     'description',
        //     'avatar',
        //     'founder_id',
        //     'is_public',
        //     'created_at'
        // ])
        // ->addSelect(DB::raw("
        //     (SELECT name FROM users WHERE users.id = societies.founder_id) as invited_by_name
        // "))
        // ->get();

        // // Transform to include full URLs and clean data
        // $pendingSocieties->transform(function ($society) {
        //     return [
        //         'id' => $society->id,
        //         'name' => $society->name,
        //         'description' => $society->description,
        //         'avatar_url' => $society->avatar_url,
        //         'is_public' => $society->is_public,
        //         'invited_by' => $society->invited_by_name ?? $society->founder?->name ?? 'Unknown',
        //         'invited_at' => $society->pivot?->invited_at ?? $society->created_at,
        //         'accept_url' => url("/societies/{$society->id}/accept-invite"), // For frontend convenience
        //     ];
        // });

        $pendingSocieties = $user->societies()
            ->wherePivot('status', 'pending')
            ->with(['founder:id,name'])
            ->get()
            ->map(function ($society) use ($user) {
                $pivot = $society->pivot;

                return [
                    'id' => $society->id,
                    'name' => $society->name,
                    'description' => $society->description,
                    'avatar_url' => $society->avatar_url,
                    'is_public' => $society->is_public,
                    'invited_by' => $society->founder?->name ?? 'Founder',
                    'invited_at' => $pivot->created_at,
                    'accept_url' => route('api.societies.accept-invite', $society->id), // Named route (optional)
                ];
            });

        return response()->json([
            'pending_invites' => $pendingSocieties,
            'total' => $pendingSocieties->count(),
        ]);
    }

    public function updateAvatar(Request $request, $id)
    {
        $society = Society::findOrFail($id);

        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        // Delete old avatar
        if ($society->avatar) {
            Storage::disk('public')->delete($society->avatar);
        }

        $path = $request->file('avatar')->store('societies', 'public');
        $society->update(['avatar' => $path]);

        return response()->json([
            'avatar_url' => $society->avatar_url,
        ]);
    }

    public function uploadDocument(Request $request, $id)
    {
        $society = Society::findOrFail($id);

        $validated = $request->validate([
            'type' => 'required|in:id_card,registration_proof,agreement,other',
            'file' => 'required|file|mimes:pdf,jpeg,png,jpg|max:5120', // 5MB max
            'description' => 'nullable|string|max:500',
        ]);

        $path = $request->file('file')->store('society_documents', 'public');

        $document = SocietyDocument::create([
            'society_id' => $society->id,
            'uploaded_by' => $request->user()->id,
            'type' => $validated['type'],
            'file_path' => $path,
            'description' => $validated['description'] ?? null,
        ]);

        return response()->json([
            'message' => 'Document uploaded successfully.',
            'document' => [
                'id' => $document->id,
                'type' => $document->type,
                'file_url' => $document->file_url,
                'description' => $document->description,
                'uploaded_at' => $document->created_at,
            ]
        ], 201);
    }

    public function listDocuments(Request $request, $id)
    {
        $society = Society::findOrFail($id);

        $documents = $society->documents()->with('uploader:id,name')->get()->map(function ($doc) {
            return [
                'id' => $doc->id,
                'type' => $doc->type,
                'file_url' => $doc->file_url,
                'description' => $doc->description,
                'uploaded_by' => $doc->uploader->name,
                'uploaded_at' => $doc->created_at,
                'approved' => $doc->approved,
            ];
        });

        return response()->json([
            'documents' => $documents,
        ]);
    }

    // POST /api/societies/{id}/contributions
    public function logContribution(Request $request, $id)
    {
        $user = $request->user();
        $society = Society::findOrFail($id);

        // Check active membership
        if (!$user->societies()->where('society_id', $id)->wherePivot('status', 'active')->exists()) {
            return response()->json(['message' => 'You are not an active member of this society.'], 403);
        }

        // Block if society not verified
        $error = $this->ensureSocietyVerified($society);
        if ($error) return $error;

        $settings = $society->settings;
        if (!$settings || !$settings->contribution_amount) {
            return response()->json(['message' => 'Society contribution settings are not configured.'], 400);
        }

        $expectedAmount = $settings->contribution_amount;

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', new ExactAmount($expectedAmount)],
            'date' => 'required|date|before_or_equal:today',
            'note' => 'nullable|string|max:255',
        ]);

        // Optional: Prevent duplicate contributions on the same date
        $duplicate = SocietyLedger::where('society_id', $society->id)
            ->where('user_id', $user->id)
            ->where('type', 'contribution')
            ->whereDate('created_at', $validated['date'])
            ->exists();

        if ($duplicate) {
            return response()->json([
                'message' => 'You have already logged a contribution for this date.',
            ], 409);
        }

        $contribution = SocietyLedger::create([
            'society_id' => $society->id,
            'user_id' => $user->id,
            'type' => 'contribution',
            'amount' => $validated['amount'],
            'description' => $validated['note'] ? 'Contribution: ' . $validated['note'] : 'Regular contribution',
            'created_at' => $validated['date'],
            'updated_at' => $validated['date'],
        ]);

        return response()->json([
            'message' => 'Contribution logged successfully!',
            'contribution' => [
                'id' => $contribution->id,
                'amount' => $contribution->amount,
                'date' => $contribution->created_at->format('Y-m-d'),
                'note' => $validated['note'],
            ],
        ], 201);
    }

    // GET /api/societies/{id}/ledger
    public function personalLedger(Request $request, $id)
    {
        $user = $request->user();
        // $society = Society::findOrFail($id);

        if (!$user->societies()->where('society_id', $id)->wherePivot('status', 'active')->exists()) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        $ledger = SocietyLedger::where('society_id', $id)
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        $totalContributed = SocietyLedger::where('society_id', $id)
            ->where('user_id', $user->id)
            ->where('type', 'contribution')
            ->sum('amount');

        $totalPayouts = SocietyLedger::where('society_id', $id)
            ->where('user_id', $user->id)
            ->where('type', 'payout')
            ->sum('amount');

        $balance = $totalContributed - $totalPayouts;

        return response()->json([
            'ledger' => $ledger,
            'summary' => [
                'total_contributed' => $totalContributed,
                'total_payouts' => $totalPayouts,
                'current_balance' => $balance,
            ],
        ]);
    }

    // GET /api/societies/{id}/rotation
    public function rotationQueue(Request $request, $id)
    {
        $user = $request->user();
        $society = Society::findOrFail($id);

        if (!$user->societies()->where('society_id', $id)->wherePivot('status', 'active')->exists()) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        $settings = $society->settings;
        $queue = $settings->rotation_queue ?? [];

        $myPosition = array_search($user->id, $queue);
        $myPosition = $myPosition !== false ? $myPosition + 1 : null;

        $queueWithNames = array_map(function ($userId) use ($society) {
            $member = $society->members()->where('user_id', $userId)->first();
            return [
                'user_id' => $userId,
                'name' => $member?->name ?? 'Unknown',
                'has_received_payout' => false, // Can be enhanced later
            ];
        }, $queue);

        return response()->json([
            'queue' => $queueWithNames,
            'my_position' => $myPosition,
            'next_up' => !empty($queue) ? $queue[0] : null,
            'cycle' => $settings->payout_cycle,
        ]);
    }

    // POST /api/societies/{id}/payouts/request
    public function requestPayout(Request $request, $id)
    {
        $user = $request->user();
        $society = Society::findOrFail($id);

        if (!$user->societies()->where('society_id', $id)->wherePivot('status', 'active')->exists()) {
            return response()->json(['message' => 'Not a member.'], 403);
        }

        $error = $this->ensureSocietyVerified($society);
        if ($error) return $error;

        $settings = $society->settings;
        $queue = $settings->rotation_queue ?? [];

        if (empty($queue) || $queue[0] != $user->id) {
            return response()->json(['message' => 'It is not your turn yet.'], 403);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'defer' => 'sometimes|boolean',
            'note' => 'nullable|string',
        ]);

        if ($validated['defer'] ?? false) {
            // Move user to end of queue
            $newQueue = array_filter($queue, fn($id) => $id != $user->id);
            $newQueue[] = $user->id;
            $settings->update(['rotation_queue' => array_values($newQueue)]);

            return response()->json(['message' => 'Payout deferred. You have been moved to the end of the queue.']);
        }

        // Create payout request (for executive approval)
        SocietyRequest::create([
            'society_id' => $id,
            'user_id' => $user->id,
            'type' => 'payout',
            'details' => json_encode([
                'amount' => $validated['amount'],
                'note' => $validated['note'] ?? null,
            ]),
        ]);

        return response()->json(['message' => 'Payout request submitted for approval.']);
    }

    // GET /api/societies/{id}/penalties
    public function myPenalties(Request $request, $id)
    {
        $user = $request->user();

        if (!$user->societies()->where('society_id', $id)->wherePivot('status', 'active')->exists()) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        $penalties = SocietyLedger::where('society_id', $id)
            ->where('user_id', $user->id)
            ->where('type', 'penalty')
            ->with('waivedBy:id,name') // Eager load the executive who waived it
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($penalty) {
                return [
                    'id' => $penalty->id,
                    'amount' => $penalty->amount,
                    'description' => $penalty->description,
                    'date' => $penalty->created_at->format('Y-m-d'),
                    'waived' => $penalty->waived,
                    'waived_at' => $penalty->waived_at?->format('Y-m-d H:i'),
                    'waived_by' => $penalty->waived
                        ? ($penalty->waivedBy?->name ?? 'Unknown Executive')
                        : null,
                    'is_active' => !$penalty->waived, // Helpful flag for frontend
                ];
            });

        // Calculate total **active** penalties only (exclude waived ones)
        $activeTotal = $penalties->where('waived', false)->sum('amount');
        $waivedTotal = $penalties->where('waived', true)->sum('amount');

        return response()->json([
            'penalties' => $penalties,
            'summary' => [
                'active_total' => $activeTotal,
                'waived_total' => $waivedTotal,
                'grand_total' => $activeTotal + $waivedTotal,
            ],
            'count' => [
                'total' => $penalties->count(),
                'active' => $penalties->where('waived', false)->count(),
                'waived' => $penalties->where('waived', true)->count(),
            ],
        ]);
    }

    public function nextDueDate(Request $request, $id)
    {
        $user = $request->user();
        $society = Society::findOrFail($id);

        if (!$user->societies()->where('society_id', $id)->wherePivot('status', 'active')->exists()) {
            return response()->json(['message' => 'Access denied.'], 403);
        }

        $settings = $society->settings;
        if (!$settings) {
            return response()->json(['message' => 'Society settings not configured.'], 400);
        }

        $frequency = $settings->frequency;

        // Calculate next due date (assuming due at end of period)
        $now = Carbon::now();
        $nextDue = match ($frequency) {
            'weekly' => $now->copy()->addWeek()->endOfWeek(),
            'monthly' => $now->copy()->addMonth()->endOfMonth(),
            'quarterly' => $now->copy()->addQuarter()->endOfQuarter(),
            default => $now->copy()->addMonth()->endOfMonth(),
        };

        // Optional: Check if already contributed for current period
        $lastContribution = SocietyLedger::where('society_id', $id)
            ->where('user_id', $user->id)
            ->where('type', 'contribution')
            ->orderByDesc('created_at')
            ->first();

        $hasContributedThisPeriod = $lastContribution && $lastContribution->created_at >= $now->copy()->startOf($frequency === 'weekly' ? 'week' : ($frequency === 'quarterly' ? 'quarter' : 'month'));

        return response()->json([
            'next_due_date' => $nextDue->format('Y-m-d'),
            'days_until_due' => $now->diffInDays($nextDue),
            'amount_expected' => $settings->contribution_amount,
            'late_fee' => $settings->late_fee,
            'has_contributed_this_period' => $hasContributedThisPeriod,
        ]);
    }

}