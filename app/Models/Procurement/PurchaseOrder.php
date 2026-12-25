<?php

namespace App\Models\Procurement;

use DomainException;
use Illuminate\Database\Eloquent\Model;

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
