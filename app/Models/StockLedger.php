<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLedger extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'location_id',
        'type', // Receipt, Issue, Transfer-Out, Transfer-In, Adjustment
        'quantity',
        'reference_document',
        'user_id',
        'notes',
    ];

    // Disable updating and deleting to enforce strict append-only ledger rules
    public static function boot()
    {
        parent::boot();

        static::updating(function ($model) {
            throw new \Exception('Stock ledger entries are immutable and cannot be updated.');
        });

        static::deleting(function ($model) {
            throw new \Exception('Stock ledger entries are immutable and cannot be deleted.');
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
