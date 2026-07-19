<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    /**
     * Track authenticated user's last activity.
     * Throttled: update DB at most once every 30 seconds per user.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();
            $cacheKey = 'user_activity_' . $user->id;

            // Only update DB every 30 seconds to reduce writes
            if (!Cache::has($cacheKey)) {
                $user->update(['last_activity_at' => now()]);
                Cache::put($cacheKey, true, 30); // 30 seconds TTL
            }
        }

        return $next($request);
    }
}
