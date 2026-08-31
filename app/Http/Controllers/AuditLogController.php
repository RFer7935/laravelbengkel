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
     */
    public function index(Request $request): JsonResponse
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

        $logs = $query->paginate($perPage);

        return response()->json($logs);
    }

    /**
     * Update an audit log entry. Added per the user's final "semua data harus bisa
     * diedit" decision, applied explicitly to this table too, with the tradeoff
     * accepted knowingly: an audit log whose entries can be edited after the fact is
     * no longer proof of what actually happened, only a record of what it currently
     * says happened. Only 'action' and 'module' are real stored columns on this model
     * -- the "Detail Catatan" text shown in the UI (AuditLog::getDetailsAttribute) is
     * derived from those two at read time, not stored, so editing action/module is
     * the only way to change what a log entry says without adding new columns.
     */
    public function update(Request $request, AuditLog $auditLog): JsonResponse
    {
        $validated = $request->validate([
            'action' => 'sometimes|string|max:50',
            'module' => 'sometimes|nullable|string|max:100',
        ]);

        $auditLog->update($validated);

        return response()->json($auditLog->fresh()->load('user:id,name,username,role_id'));
    }
}
