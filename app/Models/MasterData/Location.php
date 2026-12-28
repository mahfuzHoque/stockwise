<?php

namespace App\Models\MasterData;

use App\Models\Inventory\StockLedger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Feature 2 - one storage bin inside a warehouse. */
class Location extends Model
{
    protected $fillable = ['warehouse_id', 'zone', 'rack', 'bin'];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function stockLedgers(): HasMany
    {
        return $this->hasMany(StockLedger::class);
    }

    public function label(): string
    {
        return "{$this->zone} / {$this->rack} / {$this->bin}";
    }
}
