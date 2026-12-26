<?php

namespace App\Services;

use App\Models\Inventory\StockBalance;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class StockAvailabilityService
{
    private const UNIT_SCALE = 10000;

    public function snapshotForProductInWarehouse(
        int $productId,
        int $warehouseId,
        bool $lockForUpdate = false,
    ): array {
        $query = StockBalance::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $balance = $query->first();

        $onHandUnits = $balance ? $this->toScaledUnits($balance->on_hand) : 0;
        $reservedUnits = $balance ? $this->toScaledUnits($balance->reserved) : 0;
        $allocatedUnits = $balance ? $this->toScaledUnits($balance->allocated) : 0;
        $availableUnits = max(0, $onHandUnits - $reservedUnits - $allocatedUnits);

        return [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'on_hand' => $this->fromScaledUnits($onHandUnits),
            'reserved' => $this->fromScaledUnits($reservedUnits),
            'allocated' => $this->fromScaledUnits($allocatedUnits),
            'available' => $this->fromScaledUnits($availableUnits),
            'on_hand_units' => $onHandUnits,
            'reserved_units' => $reservedUnits,
            'allocated_units' => $allocatedUnits,
            'available_units' => $availableUnits,
        ];
    }

    public function availableQuantity(
        int $productId,
        int $warehouseId,
        bool $lockForUpdate = false,
    ): float {
        return $this->snapshotForProductInWarehouse($productId, $warehouseId, $lockForUpdate)['available'];
    }

    public function checkRequest(
        int $productId,
        int $warehouseId,
        string $requestType,
        float|int|string $requestedQuantity,
        bool $lockForUpdate = false,
    ): StockAvailabilityCheckResult {
        if (! in_array($requestType, StockAvailabilityCheckResult::REQUEST_TYPES, true)) {
            throw new InvalidArgumentException("Unsupported stock request type [{$requestType}].");
        }

        $requestedUnits = $this->toScaledUnits($requestedQuantity);

        if ($requestedUnits <= 0) {
            throw new InvalidArgumentException('Requested quantity must be greater than zero.');
        }

        $snapshot = $this->snapshotForProductInWarehouse($productId, $warehouseId, $lockForUpdate);
        $requestedValue = $this->fromScaledUnits($requestedUnits);
        $label = StockAvailabilityCheckResult::REQUEST_TYPE_LABELS[$requestType] ?? ucfirst($requestType);

        if ($requestedUnits > $snapshot['available_units']) {
            $shortfallUnits = $requestedUnits - $snapshot['available_units'];
            $shortfallValue = $this->fromScaledUnits($shortfallUnits);

            return StockAvailabilityCheckResult::rejected(
                requestType: $requestType,
                productId: $productId,
                warehouseId: $warehouseId,
                onHand: $snapshot['on_hand'],
                reserved: $snapshot['reserved'],
                allocated: $snapshot['allocated'],
                available: $snapshot['available'],
                requestedQuantity: $requestedValue,
                shortfall: $shortfallValue,
                message: "{$label} request rejected: requested {$this->formatQuantity($requestedValue)} exceeds available stock {$this->formatQuantity($snapshot['available'])} (shortfall {$this->formatQuantity($shortfallValue)}).",
            );
        }

        return StockAvailabilityCheckResult::allowed(
            requestType: $requestType,
            productId: $productId,
            warehouseId: $warehouseId,
            onHand: $snapshot['on_hand'],
            reserved: $snapshot['reserved'],
            allocated: $snapshot['allocated'],
            available: $snapshot['available'],
            requestedQuantity: $requestedValue,
            message: "{$label} request allowed: requested {$this->formatQuantity($requestedValue)} fits within available stock {$this->formatQuantity($snapshot['available'])}.",
        );
    }

    public function ensureRequestIsAllowed(
        int $productId,
        int $warehouseId,
        string $requestType,
        float|int|string $requestedQuantity,
        bool $lockForUpdate = true,
    ): StockAvailabilityCheckResult {
        $result = $this->checkRequest(
            productId: $productId,
            warehouseId: $warehouseId,
            requestType: $requestType,
            requestedQuantity: $requestedQuantity,
            lockForUpdate: $lockForUpdate,
        );

        if ($result->isRejected()) {
            throw ValidationException::withMessages([
                'quantity' => $result->message,
            ]);
        }

        return $result;
    }

    public function paginateBalances(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->filteredBalancesQuery($filters)
            ->with(['product:id,sku,name,unit_of_measure,status', 'warehouse:id,code,name,is_active'])
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function summarizeBalances(array $filters): array
    {
        $balances = $this->filteredBalancesQuery($filters)->get(['on_hand', 'reserved', 'allocated']);

        $onHandUnits = 0;
        $reservedUnits = 0;
        $allocatedUnits = 0;
        $availableUnits = 0;
        $outOfStockCount = 0;

        foreach ($balances as $balance) {
            $rowOnHand = $this->toScaledUnits($balance->on_hand);
            $rowReserved = $this->toScaledUnits($balance->reserved);
            $rowAllocated = $this->toScaledUnits($balance->allocated);
            $rowAvailable = max(0, $rowOnHand - $rowReserved - $rowAllocated);

            $onHandUnits += $rowOnHand;
            $reservedUnits += $rowReserved;
            $allocatedUnits += $rowAllocated;
            $availableUnits += $rowAvailable;

            if ($rowAvailable === 0) {
                $outOfStockCount++;
            }
        }

        return [
            'total_records' => $balances->count(),
            'total_on_hand' => $this->fromScaledUnits($onHandUnits),
            'total_reserved' => $this->fromScaledUnits($reservedUnits),
            'total_allocated' => $this->fromScaledUnits($allocatedUnits),
            'total_available' => $this->fromScaledUnits($availableUnits),
            'out_of_stock_count' => $outOfStockCount,
        ];
    }

    public function buildDetailedLookup(?int $productId, ?int $warehouseId): ?array
    {
        if (! $productId || ! $warehouseId) {
            return null;
        }

        $product = Product::find($productId, ['id', 'sku', 'name', 'unit_of_measure', 'status']);
        $warehouse = Warehouse::find($warehouseId, ['id', 'code', 'name', 'is_active']);

        if (! $product || ! $warehouse) {
            return null;
        }

        $snapshot = $this->snapshotForProductInWarehouse($product->id, $warehouse->id);

        return [
            'product' => $product,
            'warehouse' => $warehouse,
            'on_hand' => $snapshot['on_hand'],
            'reserved' => $snapshot['reserved'],
            'allocated' => $snapshot['allocated'],
            'available' => $snapshot['available'],
        ];
    }

    public function formatQuantity(float|int|string $quantity): string
    {
        $formatted = number_format((float) $quantity, 4, '.', '');

        return rtrim(rtrim($formatted, '0'), '.');
    }

    private function filteredBalancesQuery(array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $availability = $filters['availability'] ?? null;

        return StockBalance::query()
            ->when($filters['product_id'] ?? null, fn (Builder $query, $productId) => $query->where('product_id', $productId))
            ->when($filters['warehouse_id'] ?? null, fn (Builder $query, $warehouseId) => $query->where('warehouse_id', $warehouseId))
            ->when($search !== '', function (Builder $query) use ($search) {
                $escaped = addcslashes($search, '\\%_');

                $query->where(function (Builder $nested) use ($escaped) {
                    $nested->whereHas('product', function (Builder $productQuery) use ($escaped) {
                        $productQuery->where('name', 'like', "%{$escaped}%")
                            ->orWhere('sku', 'like', "%{$escaped}%");
                    })->orWhereHas('warehouse', function (Builder $warehouseQuery) use ($escaped) {
                        $warehouseQuery->where('name', 'like', "%{$escaped}%")
                            ->orWhere('code', 'like', "%{$escaped}%");
                    });
                });
            })
            ->when($availability === 'in_stock', fn (Builder $query) => $query->whereRaw('(on_hand - reserved - allocated) > 0'))
            ->when($availability === 'out_of_stock', fn (Builder $query) => $query->whereRaw('(on_hand - reserved - allocated) <= 0'));
    }

    private function toScaledUnits(float|int|string $quantity): int
    {
        $formatted = number_format((float) $quantity, 4, '.', '');
        $isNegative = str_starts_with($formatted, '-');
        $unsigned = ltrim($formatted, '-');
        [$whole, $fraction] = explode('.', $unsigned);
        $units = ((int) $whole * self::UNIT_SCALE) + (int) $fraction;

        return $isNegative ? -$units : $units;
    }

    private function fromScaledUnits(int $units): float
    {
        return $units / self::UNIT_SCALE;
    }
}
