<?php

namespace App\Models\Control;

use App\Models\Inventory\StockLedger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Feature 18: one difference to correct, and why it happened. */
class AdjustmentLine extends Model
{
    protected $fillable = [
        'adjustment_id',
        'stocktake_line_id',
        'quantity',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
        ];
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(Adjustment::class);
    }

    /** The count sheet line this difference came from. */
    public function stocktakeLine(): BelongsTo
    {
        return $this->belongsTo(StocktakeLine::class);
    }

    /** The ledger entry made on approval. Empty until then. */
    public function stockLedger(): BelongsTo
    {
        return $this->belongsTo(StockLedger::class);
    }
}