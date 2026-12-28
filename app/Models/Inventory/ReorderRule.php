<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 5 - Low-Stock Alerting: the minimum stock level configured for one
 * product in one warehouse. See AlertService::evaluate() for how this is
 * used, and ReorderRuleRequest for validation (including the unique
 * product+warehouse pair).
 */
class ReorderRule extends Model
{
    protected $fillable = [
        'product_id',
        'warehouse_id',
        'min_level',
        'max_level',
    ];

    protected function casts(): array
    {
        return [
            'min_level' => 'integer',
            'max_level' => 'integer',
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
}
