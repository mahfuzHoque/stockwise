<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApprovalThresholdRequest;
use App\Models\Procurement\ApprovalThreshold;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Feature 22 - Procurement Budget Control (approval thresholds part).
 */
class ApprovalThresholdController extends Controller
{
    public function index(): View
    {
        return view('thresholds.index', [
            'thresholds' => ApprovalThreshold::query()->orderBy('min_amount')->get(),
        ]);
    }

    public function store(ApprovalThresholdRequest $request): RedirectResponse
    {
        ApprovalThreshold::create($request->validated());

        return redirect()->route('approval-thresholds.index')->with('status', 'Threshold added.');
    }

    public function edit(ApprovalThreshold $approval_threshold): View
    {
        return view('thresholds.edit', ['threshold' => $approval_threshold]);
    }

    public function update(ApprovalThresholdRequest $request, ApprovalThreshold $approval_threshold): RedirectResponse
    {
        $approval_threshold->update($request->validated());

        return redirect()->route('approval-thresholds.index')->with('status', 'Threshold updated.');
    }

    public function destroy(ApprovalThreshold $approval_threshold): RedirectResponse
    {
        $approval_threshold->delete();

        return redirect()->route('approval-thresholds.index')->with('status', 'Threshold removed.');
    }
}
