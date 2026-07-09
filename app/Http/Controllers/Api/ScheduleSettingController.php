<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleSettingController extends Controller
{
    private array $keys = [
        'backup_enabled',
        'backup_interval_hours',
        'backup_daily_time',
        'backup_retention_days',
        'cleanup_enabled',
        'export_enabled',
        'export_time',
    ];

    private array $defaults = [
        'backup_enabled'        => 'true',
        'backup_interval_hours' => '6',
        'backup_daily_time'     => '03:00',
        'backup_retention_days' => '7',
        'cleanup_enabled'       => 'true',
        'export_enabled'        => 'true',
        'export_time'           => '23:59',
    ];

    public function index(): JsonResponse
    {
        $settings = [];
        foreach ($this->keys as $key) {
            $settings[$key] = Setting::get($key, $this->defaults[$key] ?? null);
        }

        // Include read-only last-run timestamps
        $settings['last_backup_at'] = Setting::get('last_backup_at');
        $settings['last_cleanup_at'] = Setting::get('last_cleanup_at');
        $settings['last_export_at'] = Setting::get('last_export_at');

        return response()->json($settings);
    }

    public function update(Request $request): JsonResponse
    {
        $rules = [
            'backup_enabled'        => 'nullable|in:true,false,1,0',
            'backup_interval_hours' => 'nullable|integer|min:1|max:168',
            'backup_daily_time'     => ['nullable', 'regex:/^([0-1][0-9]|2[0-3]):[0-5][0-9]$/'],
            'backup_retention_days' => 'nullable|integer|min:1|max:365',
            'cleanup_enabled'       => 'nullable|in:true,false,1,0',
            'export_enabled'        => 'nullable|in:true,false,1,0',
            'export_time'           => ['nullable', 'regex:/^([0-1][0-9]|2[0-3]):[0-5][0-9]$/'],
        ];

        $validated = $request->validate($rules);

        foreach ($validated as $key => $value) {
            Setting::set($key, $value);
        }

        Setting::flushCache();

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil disimpan.',
        ]);
    }
}
