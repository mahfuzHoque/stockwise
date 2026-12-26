<?php

namespace App\Services;

use App\Models\Control\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * Record one audit entry.
     *
     * @param string      $module      e.g. 'inventory', 'procurement', 'master_data', 'config'
     * @param string      $action      e.g. 'created', 'updated', 'approved', 'posted'
     * @param Model|null  $subject     the record that changed (optional)
     * @param array|null  $old         values before the change
     * @param array|null  $new         values after the change
     * @param string|null $description short human-readable note
     * @param string|null $documentRef e.g. 'PO-0012'
     */
    public static function log(
        string $module,
        string $action,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?string $description = null,
        ?string $documentRef = null,
    ): AuditLog {
        $user = Auth::user();

        return AuditLog::create([
            'user_id'        => $user?->id,
            'user_name'      => $user?->name,
            'module'         => $module,
            'action'         => $action,
            'auditable_type' => $subject ? $subject::class : null,
            'auditable_id'   => $subject?->getKey(),
            'document_ref'   => $documentRef,
            'description'    => $description,
            'old_values'     => $old,
            'new_values'     => $new,
            'ip_address'     => request()?->ip(),
        ]);
    }
}