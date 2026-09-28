<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $announcements = Announcement::with('user:id,name')
            ->orderBy('is_pinned', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($announcements);
    }

    public function show(Request $request, Announcement $announcement): JsonResponse
    {
        return response()->json($announcement->load('user:id,name'));
    }

    public function getActive(Request $request): JsonResponse
    {
        $user = Auth::user();
        $roleName = $user && $user->role ? $user->role->name : null;

        $announcements = Announcement::where('is_active', true)
            ->with('user:id,name')
            ->orderBy('is_pinned', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->filter(function ($announcement) use ($roleName) {
                if (empty($announcement->target_roles)) {
                    return true;
                }
                if (!$roleName) {
                    return true;
                }
                return in_array($roleName, $announcement->target_roles);
            })
            ->values();

        return response()->json($announcements);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'target_roles' => 'nullable|array',
            'target_roles.*' => 'string',
            'is_active' => 'boolean',
            'is_pinned' => 'boolean',
        ]);

        $validated['user_id'] = Auth::id();
        $announcement = Announcement::create($validated);

        return response()->json($announcement->load('user:id,name'), 201);
    }

    public function update(Request $request, Announcement $announcement): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'content' => 'sometimes|string',
            'target_roles' => 'nullable|array',
            'target_roles.*' => 'string',
            'is_active' => 'boolean',
            'is_pinned' => 'boolean',
        ]);

        $announcement->update($validated);

        return response()->json($announcement->load('user:id,name'));
    }

    public function destroy(Announcement $announcement): JsonResponse
    {
        $announcement->delete();

        return response()->json(['message' => 'Pengumuman berhasil dihapus.']);
    }
}
