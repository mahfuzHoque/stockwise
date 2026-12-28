<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Location;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Feature 3 - Real-Time Inventory Ledger.
 *
 * Append-only: every stock movement is one row here. Corrections are made by
 * posting a NEW reversing row (see LedgerService::reverse()), never by
 * editing or deleting an existing one. This is enforced below both at the
 * model level (updating()/deleting() events throw) and at the controller
 * level (InventoryController exposes no update/destroy routes at all).
 *
 * NOTE: model events do not fire for a bulk `StockLedger::where(...)->delete()`
 * query-builder call (Eloquent-only limitation) - nothing in this codebase
 * performs one, and it should stay that way. For real defense in depth,
 * consider revoking UPDATE/DELETE privileges on this table for the
 * application's DB user at the database level.
 */
class StockLedger extends Model
{
    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_ISSUE = 'issue';

    public const TYPE_TRANSFER_OUT = 'transfer_out';

    public const TYPE_TRANSFER_IN = 'transfer_in';

    public const TYPE_ADJUSTMENT = 'adjustment';

    /** @deprecated legacy value kept only so pre-Feature-3 rows stay valid. New code must not write this. */
    public const TYPE_TRANSFER_LEGACY = 'transfer';

    public const TYPES = [
        self::TYPE_RECEIPT,
        self::TYPE_ISSUE,
        self::TYPE_TRANSFER_OUT,
        self::TYPE_TRANSFER_IN,
        self::TYPE_ADJUSTMENT,
    ];

    /** @deprecated use TYPE_TRANSFER_IN */
    public const TYPE_INBOUND = self::TYPE_TRANSFER_IN;

    /** @deprecated use TYPE_TRANSFER_OUT */
    public const TYPE_OUTBOUND = self::TYPE_TRANSFER_OUT;

    /** Ledger entries have a created_at only; never an updated_at. */
    const UPDATED_AT = null;

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'location_id',
        'type',
        'quantity',
        'unit_cost',
        'reference_type',
        'reference_id',
        'notes',
        'user_id',
        'recorded_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_cost' => 'decimal:4',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $ledger) {
            throw new RuntimeException(
                'Stock ledger entries are append-only and cannot be updated. Post a reversing entry instead.'
            );
        });

        static::deleting(function (self $ledger) {
            throw new RuntimeException(
                'Stock ledger entries are append-only and cannot be deleted. Post a reversing entry instead.'
            );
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

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The ledger entry this one reverses, if `reference_type` is
     * 'ledger_reversal' (set by LedgerService::reverse()).
     */
    public function reversedEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reference_id');
    }

    /**
     * Whether this entry has already been reversed by another entry.
     */
    public function hasBeenReversed(): bool
    {
        return self::query()
            ->where('reference_type', 'ledger_reversal')
            ->where('reference_id', $this->id)
            ->exists();
    }

    /**
     * Apply the Feature 3 list filters: product, warehouse, type, user, and
     * an inclusive date range on created_at.
     *
     * @param  array{product_id?: int, warehouse_id?: int, type?: string, user_id?: int, date_from?: string, date_to?: string}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['product_id'] ?? null, fn (Builder $q, $v) => $q->where('product_id', $v))
            ->when($filters['warehouse_id'] ?? null, fn (Builder $q, $v) => $q->where('warehouse_id', $v))
            ->when($filters['type'] ?? null, fn (Builder $q, $v) => $q->where('type', $v))
            ->when($filters['user_id'] ?? null, fn (Builder $q, $v) => $q->where('user_id', $v))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $v) => $q->whereDate('created_at', '<=', $v));
    }

    /** Units in one storage location. A null location means units not assigned to any. */
    public static function stockAtLocation(int $productId, int $warehouseId, ?int $locationId): int
    {
        return (int) self::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('location_id', $locationId)
            ->sum('quantity');
    }

    /**
     * Stock on hand for a product in a warehouse: the sum of every ledger
     * entry ever posted for that pair. This is the single source of truth
     * Feature 3 asks for.
     */
    public static function stockOnHand(int $productId, int $warehouseId): int
    {
        return (int) self::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->sum('quantity');
    }
}
