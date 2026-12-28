<?php

namespace App\Http\Controllers\Control;

use App\Http\Controllers\Controller;
use App\Models\Control\Adjustment;
use App\Models\Control\Stocktake;
use App\Services\AdjustmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Feature 18: resolve the differences found by a count. */
class AdjustmentController extends Controller
{
    public function __construct(private readonly AdjustmentService $adjustments) {}

    /** The list of requests, newest first. */
    public function index(): View
    {
        return view('adjustments.index', [
            'adjustments' => Adjustment::with(['stocktake.warehouse', 'submitter', 'decider'])
                ->withCount('lines')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    /** The form where staff write a reason for each difference. */
    public function create(Stocktake $stocktake): View|RedirectResponse
    {
        if ($stocktake->isOpen()) {
            return redirect()
                ->route('stocktakes.show', $stocktake)
                ->withErrors(['adjustment' => 'Complete the count before submitting an adjustment.']);
        }

        $stocktake->load(['warehouse', 'location', 'lines.product', 'lines.batch']);

        return view('adjustments.create', [
            'stocktake' => $stocktake,
            'differences' => $stocktake->lines->filter(fn ($line) => $line->variance() !== 0.0),
        ]);
    }

    public function store(Request $request, Stocktake $stocktake): RedirectResponse
    {
        $data = $request->validate([
            'reasons' => ['required', 'array'],
            'reasons.*' => ['required', 'string', 'max:500'],
        ], [
            'reasons.required' => 'There are no differences to submit.',
            'reasons.*.required' => 'Write a reason for every difference.',
            'reasons.*.max' => 'Keep each reason under 500 characters.',
        ]);

        $adjustment = $this->adjustments->submit($stocktake, $data['reasons'], $request->user()->id);

        return redirect()
            ->route('adjustments.show', $adjustment)
            ->with('status', 'Sent for approval. Stock has not been changed yet.');
    }

    public function show(Adjustment $adjustment): View
    {
        $adjustment->load([
            'stocktake.warehouse', 'stocktake.location', 'submitter', 'decider',
            'lines.stocktakeLine.product', 'lines.stocktakeLine.batch',
        ]);

        return view('adjustments.show', ['adjustment' => $adjustment]);
    }

    public function approve(Request $request, Adjustment $adjustment): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $this->adjustments->approve($adjustment, $request->user()->id, $data['note'] ?? null);

        return redirect()
            ->route('adjustments.show', $adjustment)
            ->with('status', 'Approved. The stock has been corrected.');
    }

    public function reject(Request $request, Adjustment $adjustment): RedirectResponse
    {
        $data = $request->validate(
            ['note' => ['required', 'string', 'max:1000']],
            ['note.required' => 'Write a note to explain why you are rejecting this.'],
        );

        $this->adjustments->reject($adjustment, $request->user()->id, $data['note']);

        return redirect()
            ->route('adjustments.show', $adjustment)
            ->with('status', 'Rejected. Stock has not been changed.');
    }
}