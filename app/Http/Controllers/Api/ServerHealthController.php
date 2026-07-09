<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ServerHealthController extends Controller
{
    /**
     * Server health metrics: memory, disk, CPU, database.
     * GET /api/server/health
     */
    public function health(): JsonResponse
    {
        // PHP Memory
        $phpUsed = memory_get_usage(true);
        $phpPeak = memory_get_peak_usage(true);

        // System Memory (Linux /proc/meminfo)
        $systemMemory = $this->getSystemMemory();

        // Disk Usage
        $diskTotal = disk_total_space('/');
        $diskFree = disk_free_space('/');
        $diskUsed = $diskTotal - $diskFree;

        // CPU Load Average
        $cpuLoad = function_exists('sys_getloadavg') ? sys_getloadavg() : [0, 0, 0];

        // Database size
        $dbInfo = $this->getDatabaseInfo();

        // Server uptime
        $uptime = $this->getUptime();

        return response()->json([
            'memory' => [
                'php_used_mb'         => round($phpUsed / 1048576, 1),
                'php_peak_mb'         => round($phpPeak / 1048576, 1),
                'system_total_mb'     => $systemMemory['total'],
                'system_used_mb'      => $systemMemory['used'],
                'system_available_mb' => $systemMemory['available'],
                'system_used_percent' => $systemMemory['total'] > 0
                    ? round(($systemMemory['used'] / $systemMemory['total']) * 100, 1)
                    : 0,
            ],
            'disk' => [
                'total_gb'     => round($diskTotal / 1073741824, 1),
                'free_gb'      => round($diskFree / 1073741824, 1),
                'used_gb'      => round($diskUsed / 1073741824, 1),
                'used_percent' => $diskTotal > 0
                    ? round(($diskUsed / $diskTotal) * 100, 1)
                    : 0,
            ],
            'cpu_load' => [
                'avg_1min'  => round($cpuLoad[0], 2),
                'avg_5min'  => round($cpuLoad[1], 2),
                'avg_15min' => round($cpuLoad[2], 2),
            ],
            'database' => $dbInfo,
            'uptime_seconds' => $uptime,
            'php_version'    => PHP_VERSION,
            'laravel_version' => app()->version(),
            'timestamp'       => now()->toIso8601String(),
        ]);
    }

    /**
     * Online users list with real-time presence.
     * GET /api/server/online-users
     */
    public function onlineUsers(): JsonResponse
    {
        // Users active in last 5 minutes = online
        $threshold = now()->subMinutes(5);

        $users = User::with('role')
            ->where('is_active', true)
            ->orderByDesc('last_activity_at')
            ->get()
            ->map(function ($user) use ($threshold) {
                $isOnline = $user->last_activity_at && $user->last_activity_at >= $threshold;

                return [
                    'id'              => $user->id,
                    'name'            => $user->name,
                    'role'            => $user->role?->label ?? $user->role?->name ?? 'Unknown',
                    'role_name'       => $user->role?->name ?? 'unknown',
                    'is_online'       => $isOnline,
                    'last_activity'   => $user->last_activity_at
                        ? $user->last_activity_at->diffForHumans()
                        : 'Belum pernah login',
                    'last_activity_at' => $user->last_activity_at?->toIso8601String(),
                ];
            });

        return response()->json([
            'users'        => $users,
            'total_online' => $users->where('is_online', true)->count(),
            'total_users'  => $users->count(),
        ]);
    }

    /**
     * Heartbeat endpoint - just updates last_activity_at.
     * POST /api/server/heartbeat
     */
    public function heartbeat(): JsonResponse
    {
        // The TrackUserActivity middleware already handles the update
        return response()->json(['status' => 'ok', 'timestamp' => now()->toIso8601String()]);
    }

    /**
     * Parse /proc/meminfo for system memory on Linux.
     */
    private function getSystemMemory(): array
    {
        $result = ['total' => 0, 'used' => 0, 'available' => 0];

        if (!is_readable('/proc/meminfo')) {
            return $result;
        }

        $meminfo = @file_get_contents('/proc/meminfo');
        if ($meminfo === false) {
            return $result;
        }

        $lines = explode("\n", $meminfo);
        $data = [];
        foreach ($lines as $line) {
            if (preg_match('/^(\w+):\s+(\d+)\s+kB/', $line, $m)) {
                $data[$m[1]] = (int) $m[2];
            }
        }

        $totalKb = $data['MemTotal'] ?? 0;
        $availableKb = $data['MemAvailable'] ?? ($data['MemFree'] ?? 0);
        $usedKb = $totalKb - $availableKb;

        return [
            'total'     => round($totalKb / 1024, 0),
            'used'      => round($usedKb / 1024, 0),
            'available' => round($availableKb / 1024, 0),
        ];
    }

    /**
     * Get database size and connection info.
     */
    private function getDatabaseInfo(): array
    {
        try {
            $dbName = config('database.connections.mysql.database');

            $size = DB::selectOne(
                "SELECT ROUND(SUM(data_length + index_length) / 1048576, 2) as size_mb
                 FROM information_schema.TABLES
                 WHERE table_schema = ?",
                [$dbName]
            );

            $connections = DB::selectOne(
                "SELECT COUNT(*) as count FROM information_schema.PROCESSLIST"
            );

            $tableCount = DB::selectOne(
                "SELECT COUNT(*) as count
                 FROM information_schema.TABLES
                 WHERE table_schema = ?",
                [$dbName]
            );

            return [
                'name'             => $dbName,
                'size_mb'          => (float) ($size->size_mb ?? 0),
                'connection_count' => (int) ($connections->count ?? 0),
                'table_count'      => (int) ($tableCount->count ?? 0),
            ];
        } catch (\Exception $e) {
            return [
                'name'             => config('database.connections.mysql.database'),
                'size_mb'          => 0,
                'connection_count' => 0,
                'table_count'      => 0,
                'error'            => $e->getMessage(),
            ];
        }
    }

    /**
     * Get system uptime in seconds.
     */
    private function getUptime(): int
    {
        if (is_readable('/proc/uptime')) {
            $uptime = @file_get_contents('/proc/uptime');
            if ($uptime !== false) {
                return (int) floatval(explode(' ', $uptime)[0]);
            }
        }

        return 0;
    }
}
