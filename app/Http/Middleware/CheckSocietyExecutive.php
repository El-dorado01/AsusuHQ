<?php

namespace App\Http\Middleware;

use App\Models\SocietyMember;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckSocietyExecutive
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next)
{
    $user = $request->user();
    $societyId = $request->route('id');
    $membership = SocietyMember::where('society_id', $societyId)->where('user_id', $user->id)->first();

    if (!$membership || $membership->role !== 'executive') {
        return response()->json(['error' => 'Unauthorized'], 403);
    }

    return $next($request);
}
}
