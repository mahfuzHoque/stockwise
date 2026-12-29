<?php

namespace App\Models\Procurement;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 12 - Quality Inspection: how one delivered line was split into
 * accepted, rejected and quarantined units. Only accepted units reach stock.
 */
class Inspection extends Model
{
    protected $fillable = [
        'receiving_id',
        'purchase_order_item_id',
        'inspected_by',
        'accepted_quantity',
        'rejected_quantity',
        'quarantined_quantity',
        'reason',
        'lot_number',
        'expiry_date',
    ];

    protected function casts(): array
    {
        return [
            'accepted_quantity' => 'integer',
            'rejected_quantity' => 'integer',
            'quarantined_quantity' => 'integer',
            'released_quantity' => 'integer',
            'resolved_at' => 'datetime',
            'expiry_date' => 'date',
        ];
    }

    public function receiving(): BelongsTo
    {
        return $this->belongsTo(Receiving::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'purchase_order_item_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** Quarantined units that nobody has released or rejected yet. */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('quarantined_quantity', '>', 0)->whereNull('resolved_at');
    }

    public function heldQuantity(): int
    {
        return $this->resolved_at === null ? (int) $this->quarantined_quantity : 0;
    }

    /** Rejected on arrival, plus any quarantined units that were not released. */
    public function totalRejected(): int
    {
        $fromQuarantine = $this->resolved_at === null
            ? 0
            : $this->quarantined_quantity - $this->released_quantity;

        return $this->rejected_quantity + $fromQuarantine;
    }
}
