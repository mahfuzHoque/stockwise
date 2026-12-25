<?php

namespace App\Models\Procurement;

use App\Models\MasterData\Product;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function lineTotal(): BigDecimal
    {
        // Multiply at the supplier's precision, then round each line once to cents.
        return BigDecimal::of($this->unit_price)
            ->multipliedBy($this->ordered_quantity)
            ->toScale(2, RoundingMode::HalfUp);
    }
}
