<?php

namespace App\Models\Control;

use App\Models\MasterData\Location;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Feature 17: one count session for a warehouse or a location. */
class Stocktake extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_COMPLETED = 'completed';

    /** A new session is open until someone completes it. */
    protected $attributes = [
        'status' => self::STATUS_OPEN,
    ];

    protected $fillable = [
        'warehouse_id',
        'location_id',
        'notes',
        'started_by',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** Empty when the whole warehouse is counted. */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** The items on the count sheet. */
    public function lines(): HasMany
    {
        return $this->hasMany(StocktakeLine::class);
    }
    /** Feature 18: requests to correct stock after this count. */
    public function adjustments(): HasMany
    {
        return $this->hasMany(Adjustment::class);
    }
    
    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }
}