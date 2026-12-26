<?php

namespace App\Models\MasterData;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

/**
 * Feature 7 - Supplier Management.
 *
 * Suppliers are never hard-deleted; they are activated / deactivated.
 * The Purchase Order feature must only offer suppliers from Supplier::active().
 */
class Supplier extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'name',
        'contact_person',
        'email',
        'phone',
        'address',
        'payment_terms',
        'lead_time_days',
        'status',
    ];

    /** New suppliers are active unless told otherwise. */
    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
    ];

    protected function casts(): array
    {
        return [
            'lead_time_days' => 'integer',
        ];
    }

    // ------------------------------------------------------------------
    // Relationships
    // ------------------------------------------------------------------

    /** Products this supplier supplies, with the agreed price on the pivot. */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'supplier_products')
            ->withPivot('agreed_price')
            ->withTimestamps()
            ->orderBy('products.name');
    }

    // ------------------------------------------------------------------
    // Scopes
    // ------------------------------------------------------------------

    /**
     * Only active suppliers. The Purchase Order feature calls this when
     * building the supplier dropdown:  Supplier::active()->orderBy('name')->get()
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /** Case-insensitive "name contains" search. Empty term = no filter. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        // Escape LIKE wildcards so "50%" searches for the literal text.
        $escaped = addcslashes($term, '\\%_');

        return $query->where('name', 'like', "%{$escaped}%");
    }

    /** Paginated, name-ordered list for the index page. */
    public static function listing(?string $search = null, int $perPage = 10): LengthAwarePaginator
    {
        return static::query()
            ->search($search)
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    // ------------------------------------------------------------------
    // Status
    // ------------------------------------------------------------------

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function activate(): void
    {
        $this->update(['status' => self::STATUS_ACTIVE]);
    }

    public function deactivate(): void
    {
        $this->update(['status' => self::STATUS_INACTIVE]);
    }

    // ------------------------------------------------------------------
    // Product linking (business rules live here, not in the controller)
    // ------------------------------------------------------------------

    /**
     * Link a product with an agreed price.
     *
     * @throws ValidationException if the product is already linked or the price is not above 0
     */
    public function linkProduct(Product|int $product, float|int|string $agreedPrice): void
    {
        $productId = $this->productId($product);
        $this->assertValidPrice($agreedPrice);

        if ($this->products()->whereKey($productId)->exists()) {
            throw $this->duplicateLinkError();
        }

        try {
            $this->products()->attach($productId, ['agreed_price' => $agreedPrice]);
        } catch (UniqueConstraintViolationException) {
            // Two requests raced; the DB unique (supplier_id, product_id) index caught it.
            throw $this->duplicateLinkError();
        }
    }

    /**
     * Change the agreed price of an already-linked product.
     *
     * @throws ValidationException if the product is not linked or the price is not above 0
     */
    public function updateAgreedPrice(Product|int $product, float|int|string $agreedPrice): void
    {
        $productId = $this->productId($product);
        $this->assertValidPrice($agreedPrice);

        if (! $this->products()->whereKey($productId)->exists()) {
            throw ValidationException::withMessages([
                'product_id' => 'That product is not linked to this supplier.',
            ]);
        }

        $this->products()->updateExistingPivot($productId, ['agreed_price' => $agreedPrice]);
    }

    /** Remove the link (the product itself is untouched). */
    public function unlinkProduct(Product|int $product): void
    {
        $this->products()->detach($this->productId($product));
    }

    /**
     * Active products that are not yet linked to this supplier (for the "link product" dropdown).
     *
     * @return Collection<int, Product>
     */
    public function linkableProducts(): Collection
    {
        return Product::query()
            ->where('status', 'active')
            ->whereNotIn('id', $this->products()->pluck('products.id'))
            ->orderBy('name')
            ->get(['id', 'name', 'sku']);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function productId(Product|int $product): int
    {
        return $product instanceof Product ? (int) $product->getKey() : $product;
    }

    private function assertValidPrice(float|int|string $price): void
    {
        if (! is_numeric($price) || (float) $price <= 0) {
            throw ValidationException::withMessages([
                'agreed_price' => 'The agreed price must be greater than 0.',
            ]);
        }
    }

    private function duplicateLinkError(): ValidationException
    {
        return ValidationException::withMessages([
            'product_id' => 'This product is already linked to this supplier.',
        ]);
    }
}
