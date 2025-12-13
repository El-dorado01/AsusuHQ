<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Society;
use App\Models\User;
use App\Models\SocietyDocument;
use Illuminate\Http\Request;

class SuperAdminController extends Controller
{
    // GET /api/super/societies
    public function societies(Request $request)
    {
        $query = Society::with(['founder:id,name,email', 'coFounder:id,name,email'])
            ->withCount('members');

        // Filters
        if ($request->status === 'pending') {
            $query->where('verified', false);
        } elseif ($request->status === 'active') {
            $query->where('verified', true);
        }

        if ($request->search) {
            $query->where('name', 'like', "%{$request->search}%");
        }

        $societies = $query->orderByDesc('created_at')->paginate(20);

        return response()->json($societies);
    }

    // GET /api/super/societies/{id}
    public function societyDetail($id)
    {
        $society = Society::with([
                'founder:id,name,email,phone',
                'coFounder:id,name,email,phone',
                'settings',
                'documents.uploader:id,name',
            ])
            ->withCount('members')
            ->findOrFail($id);

        return response()->json([
            'society' => $society,
            'documents' => $society->documents->map(function ($doc) {
                return [
                    'id' => $doc->id,
                    'type' => $doc->type,
                    'file_url' => $doc->file_url,
                    'description' => $doc->description,
                    'uploaded_by' => $doc->uploader->name,
                    'uploaded_at' => $doc->created_at,
                ];
            }),
        ]);
    }

    // POST /api/super/societies/{id}/verify
    public function verifySociety(Request $request, $id)
    {
        $society = Society::findOrFail($id);

        $validated = $request->validate([
            'action' => 'required|in:approve,reject',
            'reason' => 'nullable|string|max:1000',
        ]);

        if ($validated['action'] === 'approve') {
            $society->update(['verified' => true]);
            // Optional: Notify founder
            $society->founder->notify(new \App\Notifications\SocietyApprovedNotification($society));
            $message = 'Society approved and activated!';
        } else {
            $society->update(['verified' => false]); // Already false, but explicit
            $society->founder->notify(new \App\Notifications\SocietyRejectedNotification($society, $validated['reason']));
            $message = 'Society rejected.';
        }

        return response()->json(['message' => $message]);
    }

    // GET /api/super/dashboard
    public function dashboard()
    {
        $stats = [
            'total_users' => User::count(),
            'total_societies' => Society::count(),
            'active_societies' => Society::where('verified', true)->count(),
            'pending_societies' => Society::where('verified', false)->count(),
            'total_members' => \DB::table('society_members')->where('status', 'active')->count(),
            'total_volume' => \App\Models\SocietyLedger::where('type', 'contribution')->sum('amount'),
        ];

        return response()->json($stats);
    }

    // PATCH /api/super/societies/{id}/feature
    public function toggleFeature(Request $request, $id)
    {
        $society = Society::findOrFail($id);

        $society->update([
            'featured' => !$society->featured, // Add boolean column if needed
        ]);

        return response()->json([
            'message' => $society->featured ? 'Society featured.' : 'Society unfeatured.',
            'featured' => $society->featured,
        ]);
    }

    // GET /api/super/users
    public function users(Request $request)
    {
        $users = User::select('id', 'name', 'email', 'phone', 'created_at')
            ->when($request->search, function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                  ->orWhere('email', 'like', "%{$request->search}%");
            })
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json($users);
    }
}