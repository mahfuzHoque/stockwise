<?php

namespace App\Models\MasterData;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Product extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_DISCONTINUED = 'discontinued';

    /** Oldest received batch is issued first. */
    public const ALLOCATION_FIFO = 'fifo';

    /** Batch with the earliest expiry date is issued first. */
    public const ALLOCATION_FEFO = 'fefo';

    /** New products use FIFO unless another method is chosen. */
    protected $attributes = [
        'allocation_method' => self::ALLOCATION_FIFO,
    ];

    protected $fillable = [
        'sku',
        'name',
        'description',
        'category',
        'unit_of_measure',
        'unit_cost',
        'minimum_stock_level',
        'status',
        'allocation_method',
    ];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'decimal:4',
            'minimum_stock_level' => 'integer',
        ];
    }

    /** Suppliers that sell this product, with the agreed price on the pivot. */
    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'supplier_products')->withPivot('agreed_price');
    }

    /**
     * Scope: retrieve active products only.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Scope: retrieve products by category.
     */
    public function scopeByCategory(
        Builder $query,
        string $category
    ): Builder {
        return $query->where('category', $category);
    }

    /**
     * Check whether the product is active.
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Deactivate the product without deleting its history.
     */
    public function deactivate(): bool
    {
        $this->status = self::STATUS_INACTIVE;

        return $this->save();
    }
}
