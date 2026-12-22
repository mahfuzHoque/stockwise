<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Product;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferItem extends Model
{
    protected $fillable = [
        'transfer_id',
        'product_id',
        'requested_quantity',
        'dispatched_quantity',
        'received_quantity',
        'accepted_quantity',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'requested_quantity' => 'decimal:4',
            'dispatched_quantity' => 'decimal:4',
            'received_quantity' => 'decimal:4',
            'accepted_quantity' => 'decimal:4',
        ];
    }

    // A rejected unit has still arrived, so it is no longer outstanding.
    public function outstandingQuantity(): string
    {
        return (string) BigDecimal::of($this->dispatched_quantity)
            ->minus($this->received_quantity)->strippedOfTrailingZeros();
    }

    public function rejectedQuantity(): string
    {
        return (string) BigDecimal::of($this->received_quantity)
            ->minus($this->accepted_quantity)->strippedOfTrailingZeros();
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}