<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Society;
use App\Models\SocietyLedger;
use App\Models\SocietyRequest;
use App\Models\User;
use App\Notifications\PayoutApprovedNotification;
use App\Notifications\PayoutRejectedNotification;
use App\Notifications\PenaltyWaivedNotification;
use Illuminate\Http\Request;
use App\Notifications\SocietyInvitationNotification;
use Illuminate\Support\Facades\Notification;

class AdminSocietyController extends Controller
{
    // Middleware in routes to check executive role
    private function checkSocietyVerified(Society $society)
    {
        if (!$society->verified) {
            return response()->json([
                'message' => 'This society is not yet verified. A co-founder must accept the invitation before adding members or starting contributions.'
            ], 403);
        }

        return null; // All good
    }

    private function ensureSocietyVerified(Society $society)
    {
        if (!$society->verified) {
            return response()->json([
                'message' => 'This society is not active. Contributions and payouts are disabled until co-founder verification is complete.'
            ], 403);
        }
        return null;
    }

    public function members($id)
    {
        $society = Society::findOrFail($id);
        return response()->json($society->members);
    }

    public function addMember(Request $request, $id)
    {
        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $society = Society::findOrFail($id);
        $error = $this->checkSocietyVerified($society);
        if ($error) return $error;

        $inviter = $request->user(); // The executive sending the invite

        $user = User::where('email', $validated['email'])->first();

        if (!$user) {
            return response()->json([
                'message' => 'User not found. An invitation email could not be sent.',
                'hint' => 'The user needs to register first before being added.'
            ], 404);
        }

        // Prevent duplicate invitations
        $existing = $society->members()->where('user_id', $user->id)->exists();
        if ($existing) {
            return response()->json(['message' => 'User is already a member or has a pending invite.'], 409);
        }

        // Attach with pending status
        $society->members()->attach($user->id, [
            'role' => 'member',
            'status' => 'pending'
        ]);

        // Send the email notification
        Notification::send($user, new SocietyInvitationNotification($society, $inviter));

        return response()->json([
            'message' => 'Member invited successfully! An email has been sent.',
            'invited_user' => [
                'name' => $user->name,
                'email' => $user->email,
            ]
        ]);
    }

    public function removeMember($id, $userId)
    {
        $society = Society::findOrFail($id);
        $society->members()->detach($userId);
        return response()->json(['message' => 'Member removed!']);
    }

    public function updateSettings(Request $request, $id)
    {
        $validated = $request->validate([
            'contribution_amount' => 'numeric',
            'frequency' => 'in:weekly,monthly,quarterly',
            'payout_cycle' => 'in:rotating,fixed',
            'late_fee' => 'numeric',
        ]);
        $society = Society::findOrFail($id);
        $society->settings->update($validated);
        return response()->json(['message' => 'Settings updated!']);
    }

    public function requests($id)
    {
        $society = Society::findOrFail($id);
        return response()->json($society->requests->where('status', 'pending'));
    }

    public function approveRequest(Request $request, $id)
    {
        $society = Society::findOrFail($id);

        $validated = $request->validate([
            'request_id' => 'required|exists:society_requests,id,society_id,' . $id,
            'action' => 'required|in:approve,reject',
            'reason' => 'nullable|string|max:500', // Optional rejection reason
        ]);

        $req = SocietyRequest::findOrFail($validated['request_id']);

        if ($req->status !== 'pending') {
            return response()->json(['message' => 'This request has already been handled.'], 400);
        }

        if ($validated['action'] === 'approve') {
            if ($req->type === 'payout') {
                $details = json_decode($req->details, true);

                // Log payout in ledger
                SocietyLedger::create([
                    'society_id' => $society->id,
                    'user_id' => $req->user_id,
                    'type' => 'payout',
                    'amount' => -$details['amount'], // Negative for outflow
                    'description' => $details['note'] ?? 'Payout approved by executive',
                ]);

                // Update rotation queue: Move user to end
                $settings = $society->settings;
                $queue = $settings->rotation_queue ?? [];
                $queue = array_filter($queue, fn($uid) => $uid != $req->user_id);
                $queue[] = $req->user_id;
                $settings->update(['rotation_queue' => array_values($queue)]);

                // Notify member
                $req->user->notify(new PayoutApprovedNotification($society, $details['amount']));

                $req->update(['status' => 'approved']);
                return response()->json(['message' => 'Payout approved and processed!']);
            } elseif ($req->type === 'join') {
                // Existing join approval logic
                $society->members()->attach($req->user_id, ['role' => 'member', 'status' => 'active']);
                $req->update(['status' => 'approved']);
                return response()->json(['message' => 'Join request approved!']);
            }
        } else { // Reject
            $req->update([
                'status' => 'rejected',
                'details' => json_encode(array_merge(json_decode($req->details, true) ?? [], [
                    'rejection_reason' => $validated['reason'] ?? 'No reason provided',
                ])),
            ]);

            // Notify member
            $req->user->notify(new PayoutRejectedNotification($society, $validated['reason'] ?? 'No reason provided'));

            return response()->json(['message' => 'Request rejected.']);
        }
    }

    public function fullLedger($id)
    {
        $society = Society::findOrFail($id);
        return response()->json($society->ledgers);
    }

    public function adjustRotation(Request $request, $id)
    {
        $validated = $request->validate(['rotation_queue' => 'required|array']);
        $society = Society::findOrFail($id);
        $society->settings->update(['rotation_queue' => $validated['rotation_queue']]);
        return response()->json(['message' => 'Rotation adjusted!']);
    }

    public function toggleVisibility(Request $request, $id)
    {
        $validated = $request->validate(['is_public' => 'required|boolean']);
        $society = Society::findOrFail($id);
        $society->update(['is_public' => $validated['is_public']]);
        return response()->json(['message' => 'Visibility updated!']);
    }

    public function waivePenalty(Request $request, $id, $penaltyId)
    {
        $society = Society::findOrFail($id);

        $penalty = SocietyLedger::where('society_id', $id)
            ->where('id', $penaltyId)
            ->where('type', 'penalty')
            ->firstOrFail();

        if ($penalty->waived) {
            return response()->json(['message' => 'This penalty has already been waived.'], 400);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        // Waive the penalty
        $penalty->update([
            'waived' => true,
            'waived_by' => $request->user()->id,
            'waived_at' => now(),
        ]);

        // Log reversal for audit
        SocietyLedger::create([
            'society_id' => $society->id,
            'user_id' => $penalty->user_id,
            'type' => 'adjustment',
            'amount' => -$penalty->amount, // Negative to reverse
            'description' => 'Penalty waived by executive. Reason: ' . ($validated['reason'] ?? 'No reason provided'),
        ]);

        // Notify member
        $member = User::find($penalty->user_id);
        $member->notify(new PenaltyWaivedNotification($society, $penalty->amount, $validated['reason'] ?? 'No reason provided'));

        return response()->json([
            'message' => 'Penalty waived successfully.',
            'penalty_id' => $penalty->id,
        ]);
    }
}
