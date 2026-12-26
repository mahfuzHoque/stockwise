@if ($order->isDraft() && auth()->user()->canManagePurchaseOrders())
    <form method="POST" action="{{ route('purchase-orders.submit', $order) }}" class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        @csrf
        @method('PATCH')
        <h3 class="text-lg font-semibold text-gray-900">Submit for approval</h3>
        <p class="text-gray-600">Choose the department or product category to charge. Submission locks the order for review.</p>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="scope_type" value="Budget type" />
                <select id="scope_type" name="scope_type" required class="mt-1 w-full rounded-md border-gray-300 text-sm">
                    <option value="department" @selected(old('scope_type') === 'department')>Department</option>
                    <option value="category" @selected(old('scope_type') === 'category')>Product category</option>
                </select>
            </div>
            <div>
                <x-input-label for="scope_value" value="Department or category name" />
                <x-text-input id="scope_value" name="scope_value" list="budget-names" class="mt-1 w-full text-sm"
                    :value="old('scope_value')" maxlength="255" required />
                <datalist id="budget-names">
                    @foreach ($budgets as $budget)
                        <option value="{{ $budget->scope_value }}">{{ ucfirst($budget->scope_type) }} · {{ $budget->name }}</option>
                    @endforeach
                </datalist>
            </div>
        </div>
        @if ($budgets->isEmpty() && config('budget.block_when_no_budget'))
            <p class="text-amber-800">There are no active budgets for today. Keep this order as a draft until a budget is available.</p>
        @else
            <x-primary-button>Submit order</x-primary-button>
        @endif
    </form>
@endif

@if ($order->submitted_at)
    <section class="space-y-4 rounded-lg bg-white p-6 shadow-sm">
        <h3 class="text-lg font-semibold text-gray-900">Approval history</h3>
        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-gray-500">Submitted by</dt>
                <dd>{{ $order->submitter->name }} · {{ $order->submitted_at->format('d M Y, H:i') }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">Budget</dt>
                <dd>{{ $order->budget?->name ?? 'No matching budget' }} · {{ $order->budget_scope_value }} ({{ $order->budget_scope_type }})</dd>
            </div>
            <div>
                <dt class="text-gray-500">Required at submission</dt>
                <dd>{{ ucfirst(str_replace('_', ' ', $order->requires_approval_role)) }}</dd>
            </div>
            @if ($order->reviewed_at)
                <div>
                    <dt class="text-gray-500">{{ $order->rejection_reason !== null ? 'Rejected by' : 'Approved by' }}</dt>
                    <dd>{{ $order->reviewer->name }} · {{ $order->reviewed_at->format('d M Y, H:i') }}</dd>
                </div>
            @endif
        </dl>
        @if ($order->rejection_reason !== null)
            <p class="break-words rounded-md bg-red-50 p-4 text-red-800">{{ $order->rejection_reason }}</p>
        @endif
    </section>
@endif

@if ($order->canBeReviewedBy(auth()->user()))
    <section class="grid gap-6 rounded-lg bg-white p-6 shadow-sm sm:grid-cols-2">
        <form method="POST" action="{{ route('purchase-orders.approve', $order) }}" class="space-y-3">
            @csrf
            @method('PATCH')
            @if ($order->budget)
                <p>Remaining budget <strong>{{ $order->budget->remaining_amount }}</strong></p>
                @if ($order->exceedsRemainingBudget())
                    <p class="font-medium text-amber-800">This order exceeds the remaining budget.</p>
                @endif
            @endif
            @if ($approvalProblem)
                <p class="text-red-800">{{ $approvalProblem }}</p>
            @else
                <p class="text-gray-600">Approval checks the budget again and records the order total against the applicable budget.</p>
                <button type="submit" class="rounded-md bg-green-700 px-4 py-2 font-medium text-white hover:bg-green-800">Approve order</button>
            @endif
        </form>
        <form method="POST" action="{{ route('purchase-orders.reject', $order) }}" class="space-y-3">
            @csrf
            @method('PATCH')
            <x-input-label for="rejection_reason" value="Reason for rejection" />
            <textarea id="rejection_reason" name="rejection_reason" required maxlength="1000" rows="2"
                class="w-full rounded-md border-gray-300 text-sm">{{ old('rejection_reason') }}</textarea>
            <button type="submit" class="rounded-md bg-red-700 px-4 py-2 font-medium text-white hover:bg-red-800">Reject order</button>
        </form>
    </section>
@endif
