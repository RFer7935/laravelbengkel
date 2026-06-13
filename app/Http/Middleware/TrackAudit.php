<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TrackAudit
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (Auth::check() && $request->method() !== 'GET') {
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => strtolower($request->method()),
                'module' => $request->segment(1) ?? 'system',
                'subject_type' => null,
                'subject_id' => null,
                'old_values' => null,
                'new_values' => $request->except(['password', 'password_confirmation']),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            ]);
        }

        return $response;
    }
}
