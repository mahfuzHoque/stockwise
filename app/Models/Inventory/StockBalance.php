<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    protected $fillable = [
        'product_id',
        'warehouse_id',
        'on_hand',
        'reserved',
        'allocated',
    ];

    protected function casts(): array
    {
        return [
            'on_hand' => 'decimal:4',
            'reserved' => 'decimal:4',
            'allocated' => 'decimal:4',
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

    public function availableQuantity(): float
    {
        return max(
            0,
            (float) $this->on_hand
                - (float) $this->reserved
                - (float) $this->allocated
        );
    }
}