<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    /**
     * Display a paginated list of audit logs, newest first.
     *
     * Query params:
     *   - per_page  (int, default 25)
     *   - user_id   (int, optional filter)
     *   - action    (string, optional filter: login, logout, create, update, delete)
     *   - module    (string, optional filter: user, product, etc.)
     *   - from      (date Y-m-d, optional)
     *   - to        (date Y-m-d, optional)
     *
     * For HTML requests (browser), renders admin/audit-logs.blade.php.
     * For JSON requests (API), returns paginated JSON.
     */
    public function index(Request $request)
    {
        $query = AuditLog::with('user:id,name,username,role_id')
            ->orderBy('created_at', 'desc');

        if ($userId = $request->query('user_id')) {
            $query->where('user_id', $userId);
        }

        if ($action = $request->query('action')) {
            $query->where('action', $action);
        }

        if ($module = $request->query('module')) {
            $query->where('module', $module);
        }

        if ($subjectType = $request->query('subject_type')) {
            $normalizedType = str_replace('\\', '%', urldecode($subjectType));
            $query->where('subject_type', 'LIKE', '%' . $normalizedType);
        }

        if ($subjectId = $request->query('subject_id')) {
            $query->where('subject_id', $subjectId);
        }

        if ($from = $request->query('from')) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        $perPage = min((int) $request->query('per_page', 25), 100);

        // HTML request → render the page view
        // Check if Accept header contains text/html (browser requests)
        $accept = $request->header('Accept', '*/*');
        if (strpos($accept, 'text/html') !== false && strpos($accept, 'application/json') === false) {
            $logs = $query->paginate($perPage);
            return view('admin.audit-logs', [
                'logs' => $logs,
            ]);
        }

        $logs = $query->paginate($perPage);

        return response()->json($logs);
    }

    /**
     * Update an audit log entry.
     *
     * REMOVED per C14: audit logs are immutable. The settings page table is now
     * read-only and the PUT /audit-logs/{auditLog} route is removed by B1
     * (routes/web.php). This method is kept disabled to return 410 Gone for any
     * leftover direct calls.
     */
    public function update(Request $request, AuditLog $auditLog): JsonResponse
    {
        return response()->json([
            'message' => 'Log audit tidak dapat diedit (immutable).',
        ], 410);
    }
}