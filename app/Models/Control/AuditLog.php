<?php

namespace App\Models\Control;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

class AuditLog extends Model
{
    // Append-only: rows are never updated, so there is no updated_at.
    const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'user_name',
        'module',
        'action',
        'auditable_type',
        'auditable_id',
        'document_ref',
        'description',
        'old_values',
        'new_values',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Spec rule: audit records cannot be edited or deleted.
        static::updating(function () {
            throw new LogicException('Audit log entries cannot be edited.');
        });

        static::deleting(function () {
            throw new LogicException('Audit log entries cannot be deleted.');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}