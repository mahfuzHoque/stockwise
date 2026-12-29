<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Inventory\Batch;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;

class BatchController extends Controller
{
    public function index(Request $request)
    {
        // Dates pass even when nobody runs the daily job, so check them now.
        Artisan::call('batches:refresh-status');
        $batches = Batch::query()
            ->with(['product', 'warehouse'])
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->product_id))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByRaw('expiry_date is null')   // batches with an expiry date first
            ->orderBy('expiry_date')
            ->paginate(20)
            ->withQueryString();

        return view('batches.index', [
            'batches'    => $batches,
            'products'   => Product::orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'statuses'   => [
                Batch::STATUS_ACTIVE,
                Batch::STATUS_NEAR_EXPIRY,
                Batch::STATUS_EXPIRED,
                Batch::STATUS_QUARANTINED,
            ],
        ]);
    }

    public function create()
    {
        return view('batches.create', [
            'products'   => Product::where('status', 'active')->orderBy('name')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id'        => ['required', 'exists:products,id'],
            'warehouse_id'      => ['required', 'exists:warehouses,id'],
            'lot_number'        => [
                'required', 'string', 'max:100',
                Rule::unique('batches')->where(fn ($q) => $q
                    ->where('product_id', $request->product_id)
                    ->where('warehouse_id', $request->warehouse_id)),
            ],
            'received_date'     => ['required', 'date'],
            'expiry_date'       => ['nullable', 'date', 'after_or_equal:received_date'],
            'quantity_received' => ['required', 'integer', 'min:1', 'max:99999999'],
            'notes'             => ['nullable', 'string', 'max:1000'],
        ], [
            'lot_number.unique' => 'This lot number already exists for that product in that warehouse.',
        ]);

        $batch = new Batch($data);
        $batch->status = $batch->computeStatus();   // near-expiry/expired flagged on entry
        $batch->save();

        AuditLogger::log(
            'inventory', 'batch_recorded', $batch,
            null,
            [
                'lot_number'  => $batch->lot_number,
                'expiry_date' => $batch->expiry_date?->format('Y-m-d'),
                'quantity'    => rtrim(rtrim((string) $batch->quantity_received, '0'), '.'),
                'status'      => $batch->status,
            ],
            "Batch {$batch->lot_number} recorded",
            $batch->lot_number,
        );

        return redirect()->route('batches.index')
            ->with('status', "Batch {$batch->lot_number} recorded.");
    }

    public function quarantine(Batch $batch): RedirectResponse
    {
        $old = $batch->status;
        $batch->update(['status' => Batch::STATUS_QUARANTINED]);

        AuditLogger::log(
            'inventory', 'batch_quarantined', $batch,
            ['status' => $old], ['status' => $batch->status],
            "Batch {$batch->lot_number} quarantined",
            $batch->lot_number,
        );

        return back()->with('status', "Batch {$batch->lot_number} quarantined.");
    }

    public function release(Batch $batch): RedirectResponse
    {
        $old = $batch->status;

        // Leaving quarantine: fall back to the status its expiry date implies.
        $batch->status = Batch::STATUS_ACTIVE;
        $batch->status = $batch->computeStatus();
        $batch->save();

        AuditLogger::log(
            'inventory', 'batch_released', $batch,
            ['status' => $old], ['status' => $batch->status],
            "Batch {$batch->lot_number} released from quarantine",
            $batch->lot_number,
        );

        return back()->with('status', "Batch {$batch->lot_number} released from quarantine.");
    }
}