<?php

namespace App\Http\Middleware;

use App\Support\ParticipantProfileCompletion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureParticipantProfileComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user || $user->primaryRole() !== 'participant' || $request->routeIs('logout', 'complaints.*')) {
            return $next($request);
        }

        $missing = ParticipantProfileCompletion::missing($user);
        if ($missing === []) {
            return $next($request);
        }

        $request->session()->forget('user_role_context');
        if ($request->routeIs('participant.profile.complete', 'participant.profile.store', 'profile.address-search')) {
            return $next($request);
        }

        if ($request->routeIs('participant.program-registration') && $request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Lengkapi profil untuk melanjutkan.',
                'missing_profile_fields' => $missing,
                'profile_url' => route('participant.profile.complete'),
            ], 403);
        }

        return to_route('participant.profile.complete');
    }
}
