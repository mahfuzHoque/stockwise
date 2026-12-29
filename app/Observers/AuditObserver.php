<?php

namespace App\Observers;

use App\Models\Inventory\ReorderRule;
use App\Models\Inventory\StockLedger;
use App\Models\MasterData\Location;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Procurement\ApprovalThreshold;
use App\Models\Procurement\Budget;
use App\Models\Procurement\PurchaseOrder;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Feature 23: writes an audit entry whenever one of these records changes. */
class AuditObserver
{
    /** What is watched, and the module name shown in the audit log. */
    public const MODULES = [
        StockLedger::class => 'inventory',
        PurchaseOrder::class => 'procurement',
        Budget::class => 'config',
        ApprovalThreshold::class => 'config',
        ReorderRule::class => 'config',
        Product::class => 'master_data',
        Supplier::class => 'master_data',
        Warehouse::class => 'master_data',
        Location::class => 'master_data',
    ];

    /** These change on every save, so they say nothing useful. */
    private const IGNORED = ['id', 'created_at', 'updated_at'];

    public function created(Model $model): void
    {
        if ($model instanceof StockLedger) {
            $this->logStockChange($model);

            return;
        }

        $this->log($model, 'created', null, Arr::except($model->getAttributes(), self::IGNORED));
    }

    public function updated(Model $model): void
    {
        $new = Arr::except($model->getChanges(), self::IGNORED);

        if ($new === []) {
            return;
        }

        // An order that moves on is logged by its new status, such as "approved".
        $action = $model instanceof PurchaseOrder && isset($new['status']) ? $new['status'] : 'updated';

        $this->log($model, $action, Arr::only($model->getRawOriginal(), array_keys($new)), $new);
    }

    public function deleted(Model $model): void
    {
        $this->log($model, 'deleted', Arr::except($model->getRawOriginal(), self::IGNORED), null);
    }

    private function log(Model $model, string $action, ?array $old, ?array $new): void
    {
        $document = $this->document($model);

        AuditLogger::log(
            self::MODULES[$model::class],
            $action,
            $model,
            $old,
            $new,
            Str::headline(class_basename($model)).' '.($model->name ?? $document).' '.str_replace('_', ' ', $action),
            $document,
        );
    }

    /** Every way of changing stock posts a ledger entry, so this covers them all. */
    private function logStockChange(StockLedger $entry): void
    {
        $after = StockLedger::stockOnHand($entry->product_id, $entry->warehouse_id);
        $action = $entry->reference_type === 'ledger_reversal' ? 'stock_reversal' : "stock_{$entry->type}";
        $sign = $entry->quantity > 0 ? '+' : '';

        AuditLogger::log(
            self::MODULES[StockLedger::class],
            $action,
            $entry,
            ['on_hand' => $after - $entry->quantity],
            ['on_hand' => $after],
            Str::limit("{$sign}{$entry->quantity} {$entry->product->sku} at {$entry->warehouse->name}. {$entry->notes}", 240),
            $this->document($entry),
        );
    }

    /** The text people can search for in the Document box. */
    private function document(Model $model): string
    {
        return match ($model::class) {
            StockLedger::class => "LEDGER-{$model->getKey()}",
            PurchaseOrder::class => "PO-{$model->getKey()}",
            Product::class => Str::limit($model->sku, 90),
            Warehouse::class => Str::limit($model->code, 90),
            default => Str::headline(class_basename($model))." #{$model->getKey()}",
        };
    }
}
