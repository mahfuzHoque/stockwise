<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 5 - Low-Stock Alerting: one row per breach. Created and resolved
 * exclusively by AlertService::evaluate() - never edited directly by a
 * controller, so the active/resolved lifecycle stays consistent.
 */
class Alert extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'current_stock',
        'min_level',
        'status',
        'triggered_at',
        'resolved_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
    ];

    protected function casts(): array
    {
        return [
            'current_stock' => 'integer',
            'min_level' => 'integer',
            'triggered_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** Used by the Operational Dashboard (Feature 25) and the alerts list. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeResolved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_RESOLVED);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
