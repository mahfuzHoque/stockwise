<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Batch extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_NEAR_EXPIRY = 'near_expiry';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_QUARANTINED = 'quarantined';

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'lot_number',
        'received_date',
        'expiry_date',
        'quantity_received',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'expiry_date' => 'date',
            'quantity_received' => 'decimal:4',
            'quantity_remaining' => 'decimal:4',
        ];
    }

    /** A new batch starts out full: nothing has been issued from it yet. */
    protected static function booted(): void
    {
        static::creating(function (Batch $batch) {
            if ($batch->quantity_remaining === null) {
                $batch->quantity_remaining = $batch->quantity_received;
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * The status this batch should have today, based on its expiry date.
     * Quarantine is a manual decision, so it is never changed automatically.
     */
    public function computeStatus(?Carbon $today = null): string
    {
        if ($this->status === self::STATUS_QUARANTINED) {
            return self::STATUS_QUARANTINED;
        }

        if ($this->expiry_date === null) {
            return self::STATUS_ACTIVE;
        }

        $today = ($today ?? now())->copy()->startOfDay();

        if ($this->expiry_date->lt($today)) {
            return self::STATUS_EXPIRED;
        }

        $windowEnd = $today->copy()->addDays(config('batch.near_expiry_days'));

        if ($this->expiry_date->lte($windowEnd)) {
            return self::STATUS_NEAR_EXPIRY;
        }

        return self::STATUS_ACTIVE;
    }

    /** Save the computed status if it changed. Returns true when it changed. */
    public function refreshStatus(): bool
    {
        $new = $this->computeStatus();

        if ($new === $this->status) {
            return false;
        }

        $this->status = $new;
        $this->save();

        return true;
    }

    /**
     * Spec rule: expired batches are blocked from allocation.
     * Quarantined batches are blocked too, since they are held stock.
     */
    public function isAllocatable(): bool
    {
        return in_array($this->computeStatus(), [
            self::STATUS_ACTIVE,
            self::STATUS_NEAR_EXPIRY,
        ], true);
    }
}