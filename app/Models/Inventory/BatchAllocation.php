<?php

namespace App\Models\Inventory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row per batch used by a stock issue. */
class BatchAllocation extends Model
{
    protected $fillable = [
        'stock_ledger_id',
        'batch_id',
        'quantity',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
        ];
    }

    /** The stock issue this quantity was taken for. */
    public function stockLedger(): BelongsTo
    {
        return $this->belongsTo(StockLedger::class);
    }

    /** The batch this quantity was taken from. */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}