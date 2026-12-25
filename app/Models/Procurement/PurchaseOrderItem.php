<?php

namespace App\Models\Procurement;

use App\Models\MasterData\Product;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderItem extends Model
{
    protected function casts(): array
    {
        return ['ordered_quantity' => 'integer', 'unit_price' => 'decimal:4'];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function receiptLines(): HasMany
    {
        return $this->hasMany(ReceivingItem::class);
    }

    public function receivedQuantity(): int
    {
        return (int) $this->receiptLines->sum('quantity');
    }

    /** Negative means missing, positive means excess. */
    public function varianceQuantity(): int
    {
        return $this->receivedQuantity() - $this->ordered_quantity;
    }

    public function varianceLabel(): string
    {
        $difference = $this->varianceQuantity();

        return match (true) {
            $difference < 0 => abs($difference).' missing',
            $difference > 0 => $difference.' excess',
            default => 'Exact',
        };
    }

    public function outstandingQuantity(): int
    {
        return max(0, -$this->varianceQuantity());
    }

    public function remainingAllowance(int $percent): int
    {
        // Apply the allowance to the original line once, never to each shipment.
        $extra = $percent >= 0 && $percent <= 100
            ? intdiv($this->ordered_quantity * $percent, 100)
            : 0;

        return max(0, $this->ordered_quantity + $extra - $this->receivedQuantity());
    }

    public function lineTotal(): BigDecimal
    {
        // Multiply at the supplier's precision, then round each line once to cents.
        return BigDecimal::of($this->unit_price)
            ->multipliedBy($this->ordered_quantity)
            ->toScale(2, RoundingMode::HalfUp);
    }
}
