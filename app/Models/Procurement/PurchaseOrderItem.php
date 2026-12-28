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
        return [
            'ordered_quantity' => 'integer',
            'cancelled_quantity' => 'integer',
            'unit_price' => 'decimal:4',
        ];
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

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    /** Delivered units waiting for a quarantine decision. They are not in stock. */
    public function heldQuantity(): int
    {
        return (int) $this->inspections->sum(fn (Inspection $inspection) => $inspection->heldQuantity());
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
        return max(0, -$this->varianceQuantity() - (int) $this->cancelled_quantity);
    }

    public function remainingAllowance(int $percent): int
    {
        if ($this->cancelled_quantity > 0) {
            return 0;
        }

        // Apply the allowance to the original line once, never to each shipment.
        $extra = $percent >= 0 && $percent <= 100
            ? intdiv($this->ordered_quantity * $percent, 100)
            : 0;

        return max(0, $this->ordered_quantity + $extra - $this->receivedQuantity() - $this->heldQuantity());
    }

    public function lineTotal(): BigDecimal
    {
        return $this->amountFor($this->ordered_quantity);
    }

    public function unreceivedAmount(): BigDecimal
    {
        // Subtract two rounded totals so a split line never loses a cent.
        // An excess on this line cannot pay for a shortage on another line.
        $received = min($this->ordered_quantity, $this->receivedQuantity());

        return $this->lineTotal()->minus($this->amountFor($received));
    }

    private function amountFor(int $quantity): BigDecimal
    {
        // Multiply at the supplier's precision, then round each line once to cents.
        return BigDecimal::of($this->unit_price)
            ->multipliedBy($quantity)
            ->toScale(2, RoundingMode::HalfUp);
    }
}
