<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLedger extends Model
{
    public const TYPE_INBOUND = 'INBOUND';
    public const TYPE_OUTBOUND = 'OUTBOUND';
    public const TYPE_ADJUSTMENT = 'ADJUSTMENT';
    public const TYPE_TRANSFER = 'TRANSFER';

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'transaction_type',
        'quantity',
        'unit_cost',
        'reference_type',
        'reference_id',
        'user_id',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'recorded_at' => 'datetime',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}