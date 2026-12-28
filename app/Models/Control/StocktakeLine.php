<?php

namespace App\Models\Control;

use App\Models\Inventory\Batch;
use App\Models\MasterData\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Feature 17: one item on a count sheet. */
class StocktakeLine extends Model
{
    protected $fillable = [
        'stocktake_id',
        'product_id',
        'batch_id',
        'system_quantity',
        'counted_quantity',
    ];

    protected function casts(): array
    {
        return [
            'system_quantity' => 'decimal:4',
            'counted_quantity' => 'decimal:4',
        ];
    }

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(Stocktake::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Empty for stock that is not in any batch. */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function isCounted(): bool
    {
        return $this->counted_quantity !== null;
    }

    /** Counted minus system. Negative means stock is missing. */
    public function variance(): ?float
    {
        if (! $this->isCounted()) {
            return null;
        }

        return round((float) $this->counted_quantity - (float) $this->system_quantity, 4);
    }
}