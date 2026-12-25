<?php

namespace App\Models\Procurement;

use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    protected $attributes = ['status' => 'draft'];

    // These are lifecycle rules. The service must also check the actor,
    // budget and delivery quantities before saving an order.
    private const TRANSITIONS = [
        'draft' => ['submitted', 'cancelled'],
        'submitted' => ['approved', 'rejected', 'cancelled'],
        'approved' => ['partially_received', 'received', 'cancelled'],
        'partially_received' => ['received'],
        'received' => ['closed'],
        'rejected' => [],
        'cancelled' => [],
        'closed' => [],
    ];

    protected function casts(): array
    {
        return ['expected_delivery_date' => 'date', 'total_amount' => 'decimal:2'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function canTransitionTo(string $next): bool
    {
        return in_array($next, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function transitionTo(string $next): void
    {
        if (! $this->canTransitionTo($next)) {
            throw new DomainException("Cannot change a purchase order from {$this->status} to {$next}.");
        }

        $this->status = $next;
    }

    public function canReceive(): bool
    {
        // A partially received order was already approved.
        return in_array($this->status, ['approved', 'partially_received'], true);
    }
}
