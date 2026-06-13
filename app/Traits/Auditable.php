<?php

namespace App\Traits;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

trait Auditable
{
    public static function bootAuditable()
    {
        static::created(function ($model) {
            $model->logAudit('create', null, $model->getAttributes());
        });

        static::updated(function ($model) {
            $oldValues = array_intersect_key($model->getOriginal(), $model->getChanges());
            $newValues = $model->getChanges();
            
            // Exclude updated_at if it's the only change
            if (count($newValues) === 1 && isset($newValues['updated_at'])) {
                return;
            }

            $model->logAudit('update', $oldValues, $newValues);
        });

        static::deleted(function ($model) {
            $model->logAudit('delete', $model->getAttributes(), null);
        });
    }

    protected function logAudit(string $action, ?array $oldValues, ?array $newValues)
    {
        // Avoid infinite loop if logging AuditLog itself
        if ($this instanceof AuditLog) {
            return;
        }

        // Determine module name from class name
        $module = strtolower(class_basename($this));

        // Get authenticated user ID
        $userId = Auth::id();

        // Get IP and User Agent
        $ipAddress = Request::ip();
        $userAgent = substr((string) Request::userAgent(), 0, 1000);

        AuditLog::create([
            'user_id' => $userId,
            'action' => $action,
            'module' => $module,
            'subject_type' => get_class($this),
            'subject_id' => $this->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
        ]);
    }
}
