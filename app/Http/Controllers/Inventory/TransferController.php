<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Inventory\StockBalance;
use App\Models\Inventory\StockLedger;
use App\Models\Inventory\Transfer;
use App\Models\Inventory\TransferItem;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Services\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * NOTE (Feature 3 integration): dispatch() and receive() used to write to
 * stock_ledgers directly. dispatch() had a real bug - it stored the
 * OUTBOUND row with a POSITIVE quantity, so summing the ledger would have
 * counted outgoing stock as incoming (fixed for historic rows by the
 * Feature 3 migration's data-remap step). Both methods now call
 * LedgerService::post() instead, which posts the ledger row AND updates
 * StockBalance.on_hand in one place, and also triggers Feature 5's
 * low-stock evaluation automatically. The manual `$balance->on_hand = ...;
 * $balance->save();` lines that used to sit next to these ledger writes
 * have been removed - LedgerService owns that write now, so doing it twice
 * here would double-count the movement.
 *
 * Ledger quantities are integers (Feature 3 spec), while transfer items
 * here keep their original decimal(12,4) precision for backward
 * compatibility with StockBalance. A transfer quantity with a fractional
 * part is rounded to the nearest whole unit when posted to the ledger; see
 * the Feature 3 write-up for why.
 */
class TransferController extends Controller
{
    public function __construct(private readonly LedgerService $ledgerService) {}

    public function index(): View
    {
        $transfers = Transfer::with([
            'sourceWarehouse',
            'destinationWarehouse',
            'creator',
        ])
            ->withCount('items')
            ->latest()
            ->paginate(10);

        return view('transfers.index', compact('transfers'));
    }

    public function create(): View
    {
        $warehouses = Warehouse::where('is_active', true)
            ->orderBy('name')
            ->get();

        $products = Product::active()
            ->orderBy('name')
            ->get();

        return view('transfers.create', compact(
            'warehouses',
            'products'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'source_warehouse_id' => [
                'required',
                'integer',
                'exists:warehouses,id',
            ],
            'destination_warehouse_id' => [
                'required',
                'integer',
                'different:source_warehouse_id',
                'exists:warehouses,id',
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                'integer',
                'distinct',
                'exists:products,id',
            ],
            'items.*.quantity' => [
    'required',
    'integer',
    'min:1',
    'max:99999999',
],
        ]);

        $transfer = DB::transaction(function () use (
            $validated,
            $request
        ) {
            $source = Warehouse::whereKey(
                $validated['source_warehouse_id']
            )->lockForUpdate()->firstOrFail();

            $destination = Warehouse::whereKey(
                $validated['destination_warehouse_id']
            )->lockForUpdate()->firstOrFail();

            if (!$source->is_active || !$destination->is_active) {
                throw ValidationException::withMessages([
                    'warehouse' => 'Both warehouses must be active.',
                ]);
            }

            if ($source->id === $destination->id) {
                throw ValidationException::withMessages([
                    'destination_warehouse_id' =>
                        'Source and destination must be different.',
                ]);
            }

            $transfer = Transfer::create([
                'transfer_number' => 'TRF-' .
                    now()->format('YmdHis') . '-' .
                    strtoupper(Str::random(6)),
                'source_warehouse_id' => $source->id,
                'destination_warehouse_id' => $destination->id,
                'status' => Transfer::STATUS_DRAFT,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            foreach ($validated['items'] as $item) {
                $product = Product::whereKey($item['product_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (!$product->isActive()) {
                    throw ValidationException::withMessages([
                        'items' => "Product {$product->sku} is not active.",
                    ]);
                }

                $transfer->items()->create([
                    'product_id' => $product->id,
                    'requested_quantity' => $item['quantity'],
                    'dispatched_quantity' => 0,
                    'received_quantity' => 0,
                    'accepted_quantity' => 0,
                ]);
            }

            return $transfer;
        });

        return redirect()
            ->route('transfers.show', $transfer)
            ->with('success', 'Transfer created successfully.');
    }

    public function show(Transfer $transfer): View
    {
        $transfer->load([
            'items.product',
            'sourceWarehouse',
            'destinationWarehouse',
            'creator',
        ]);

        $sourceBalances = StockBalance::where(
            'warehouse_id',
            $transfer->source_warehouse_id
        )
            ->get()
            ->keyBy('product_id');

        return view('transfers.show', compact(
            'transfer',
            'sourceBalances'
        ));
    }

    public function dispatch(
        Request $request,
        Transfer $transfer
    ): RedirectResponse {
        DB::transaction(function () use ($request, $transfer) {
            $lockedTransfer = Transfer::whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransfer->status !== Transfer::STATUS_DRAFT) {
                throw ValidationException::withMessages([
                    'transfer' => 'Only draft transfers can be dispatched.',
                ]);
            }

            $source = Warehouse::whereKey(
                $lockedTransfer->source_warehouse_id
            )->lockForUpdate()->firstOrFail();

            $destination = Warehouse::whereKey(
                $lockedTransfer->destination_warehouse_id
            )->lockForUpdate()->firstOrFail();

            if (!$source->is_active || !$destination->is_active) {
                throw ValidationException::withMessages([
                    'warehouse' => 'Both warehouses must be active.',
                ]);
            }

            $items = $lockedTransfer->items()
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'transfer' => 'This transfer has no products.',
                ]);
            }

            foreach ($items as $item) {
                $balance = StockBalance::where(
                    'warehouse_id',
                    $source->id
                )
                    ->where('product_id', $item->product_id)
                    ->lockForUpdate()
                    ->first();

                if (!$balance) {
                    throw ValidationException::withMessages([
                        'stock' => "No stock balance exists for product {$item->product_id}.",
                    ]);
                }

                $available = $this->toUnits($balance->on_hand)
                    - $this->toUnits($balance->reserved)
                    - $this->toUnits($balance->allocated);

                $requested = $this->toUnits(
                    $item->requested_quantity
                );
                $product = Product::whereKey($item->product_id)
    ->lockForUpdate()
    ->firstOrFail();

if (! $product->isActive()) {
    throw ValidationException::withMessages([
        'items' => "Product {$product->sku} is no longer active.",
    ]);
}

if ($requested <= 0 || $requested % 10000 !== 0) {
    throw ValidationException::withMessages([
        'items' => 'Create a new draft with positive whole units.',
    ]);
}
                if ($available < $requested) {
                    throw ValidationException::withMessages([
                        'stock' => "Insufficient available stock for {$item->product->name}. Available: " .
                            $this->fromUnits($available) .
                            ', Requested: ' .
                            $this->fromUnits($requested),
                    ]);
                }

                $item->dispatched_quantity =
                    $item->requested_quantity;

                $item->save();

                // LedgerService posts the ledger row AND decrements
                // StockBalance.on_hand for us (see class doc-block above).
                $this->ledgerService->post(
                    productId: $item->product_id,
                    warehouseId: $source->id,
                    type: StockLedger::TYPE_TRANSFER_OUT,
                    quantity: -(int) round((float) $item->requested_quantity),
                    referenceType: 'transfer',
                    referenceId: $lockedTransfer->id,
                    userId: $request->user()->id,
                );
            }

            $lockedTransfer->status = Transfer::STATUS_IN_TRANSIT;
            $lockedTransfer->dispatched_at = now();
            $lockedTransfer->save();
        });

        return redirect()
            ->route('transfers.show', $transfer)
            ->with('success', 'Transfer dispatched. Source stock has been deducted.');
    }

    public function receive(
        Request $request,
        Transfer $transfer
    ): RedirectResponse {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.transfer_item_id' => [
                'required',
                'integer',
                'distinct',
                'exists:transfer_items,id',
            ],
            'items.*.received_quantity' => [
    'required',
    'integer',
    'min:0',
    'max:99999999',
],

'items.*.accepted_quantity' => [
    'required',
    'integer',
    'min:0',
    'max:99999999',
],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use (
            $request,
            $transfer,
            $validated
        ) {
            $lockedTransfer = Transfer::whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($lockedTransfer->status, [
                Transfer::STATUS_IN_TRANSIT,
                Transfer::STATUS_PARTIALLY_RECEIVED,
            ], true)) {
                throw ValidationException::withMessages([
                    'transfer' => 'This transfer cannot receive stock in its current status.',
                ]);
            }

            $destination = Warehouse::whereKey(
                $lockedTransfer->destination_warehouse_id
            )->lockForUpdate()->firstOrFail();

            if (!$destination->is_active) {
                throw ValidationException::withMessages([
                    'warehouse' => 'The destination warehouse is inactive.',
                ]);
            }

            $hasReceivedQuantity = false;

            foreach ($validated['items'] as $receivedItem) {
                $item = TransferItem::whereKey(
                    $receivedItem['transfer_item_id']
                )
                    ->where('transfer_id', $lockedTransfer->id)
                    ->lockForUpdate()
                    ->first();

                if (!$item) {
                    throw ValidationException::withMessages([
                        'items' => 'An item does not belong to this transfer.',
                    ]);
                }

                $received = $this->toUnits(
                    $receivedItem['received_quantity']
                );

                $accepted = $this->toUnits(
                    $receivedItem['accepted_quantity']
                );

                if ($accepted > $received) {
                    throw ValidationException::withMessages([
                        'items' => 'Accepted quantity cannot exceed received quantity.',
                    ]);
                }

                if ($received === 0) {
                    if ($accepted !== 0) {
                        throw ValidationException::withMessages([
                            'items' => 'Accepted quantity must be zero when nothing is received.',
                        ]);
                    }

                    continue;
                }

                $hasReceivedQuantity = true;

                $alreadyReceived = $this->toUnits(
                    $item->received_quantity
                );

                $dispatched = $this->toUnits(
                    $item->dispatched_quantity
                );
                if ($dispatched % 10000 !== 0 ||
    $alreadyReceived % 10000 !== 0 ||
    $this->toUnits($item->accepted_quantity) % 10000 !== 0) {

    throw ValidationException::withMessages([
        'items' => 'Review this fractional transfer before receiving more stock.',
    ]);
}
                if ($received > ($dispatched - $alreadyReceived)) {
                    throw ValidationException::withMessages([
                        'items' => "Cannot receive more than the remaining dispatched quantity for {$item->product->name}.",
                    ]);
                }

                $item->received_quantity = $this->fromUnits(
                    $alreadyReceived + $received
                );

                $item->accepted_quantity = $this->fromUnits(
                    $this->toUnits($item->accepted_quantity) + $accepted
                );

                if (!empty($receivedItem['notes'])) {
                    $item->notes = trim(
                        ($item->notes ? $item->notes . "\n" : '') .
                        $receivedItem['notes']
                    );
                }

                $item->save();

                if ($accepted > 0) {
                    // LedgerService posts the ledger row AND creates/
                    // increments StockBalance.on_hand for us (see class
                    // doc-block above) - no need to touch StockBalance here.
                    $this->ledgerService->post(
                        productId: $item->product_id,
                        warehouseId: $destination->id,
                        type: StockLedger::TYPE_TRANSFER_IN,
                        quantity: (int) round($accepted / 10000),
                        referenceType: 'transfer',
                        referenceId: $lockedTransfer->id,
                        userId: $request->user()->id,
                    );
                }
            }

            if (!$hasReceivedQuantity) {
                throw ValidationException::withMessages([
                    'items' => 'Enter a received quantity for at least one product.',
                ]);
            }

            $allReceived = $lockedTransfer->items()
                ->get()
                ->every(function ($item) {
                    return $this->toUnits($item->received_quantity)
                        === $this->toUnits($item->dispatched_quantity);
                });

            if ($allReceived) {
                $lockedTransfer->status = Transfer::STATUS_RECEIVED;
                $lockedTransfer->received_at = now();
            } else {
                $lockedTransfer->status =
                    Transfer::STATUS_PARTIALLY_RECEIVED;
            }

            $lockedTransfer->save();
        });

        return redirect()
            ->route('transfers.show', $transfer)
            ->with('success', 'Received quantities recorded successfully.');
    }

    public function cancel(Transfer $transfer): RedirectResponse
    {
        $lockedTransfer = DB::transaction(function () use ($transfer) {
            $lockedTransfer = Transfer::whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransfer->status !== Transfer::STATUS_DRAFT) {
                throw ValidationException::withMessages([
                    'transfer' => 'Only draft transfers can be cancelled.',
                ]);
            }

            $lockedTransfer->status = Transfer::STATUS_CANCELLED;
            $lockedTransfer->save();

            return $lockedTransfer;
        });

        return redirect()
            ->route('transfers.show', $lockedTransfer)
            ->with('success', 'Transfer cancelled successfully.');
    }

    private function toUnits(string|int|float $quantity): int
    {
        $formatted = number_format((float) $quantity, 4, '.', '');
        [$whole, $fraction] = explode('.', $formatted);

        return ((int) $whole * 10000) + (int) $fraction;
    }

    private function fromUnits(int $units): string
    {
        return number_format($units / 10000, 4, '.', '');
    }
}
