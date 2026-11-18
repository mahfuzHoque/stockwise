{{-- Shared by create + edit. Expects: $budget, $action, $method, $submitLabel --}}
<form method="POST" action="{{ $action }}" class="space-y-6">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div>
        <x-input-label for="name" value="Budget name *" />
        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $budget->name)" required autofocus />
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
        <div>
            <x-input-label for="scope_type" value="Scope type *" />
            <select id="scope_type" name="scope_type" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                @foreach (['department' => 'Department', 'category' => 'Category'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('scope_type', $budget->scope_type ?? 'department') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('scope_type')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="scope_value" value="Scope value * (e.g. Operations)" />
            <x-text-input id="scope_value" name="scope_value" type="text" class="mt-1 block w-full" :value="old('scope_value', $budget->scope_value)" required />
            <x-input-error :messages="$errors->get('scope_value')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="period_start" value="Period start *" />
            <x-text-input id="period_start" name="period_start" type="date" class="mt-1 block w-full" :value="old('period_start', optional($budget->period_start)->toDateString())" required />
            <x-input-error :messages="$errors->get('period_start')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="period_end" value="Period end *" />
            <x-text-input id="period_end" name="period_end" type="date" class="mt-1 block w-full" :value="old('period_end', optional($budget->period_end)->toDateString())" required />
            <x-input-error :messages="$errors->get('period_end')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="limit_amount" value="Limit amount *" />
            <x-text-input id="limit_amount" name="limit_amount" type="number" step="0.01" min="0.01" class="mt-1 block w-full" :value="old('limit_amount', $budget->limit_amount)" required />
            <x-input-error :messages="$errors->get('limit_amount')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="status" value="Status" />
            <select id="status" name="status" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                @foreach (['active' => 'Active', 'inactive' => 'Inactive'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('status', $budget->status) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('status')" class="mt-2" />
        </div>
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $submitLabel }}</x-primary-button>
        <a href="{{ route('budgets.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancel</a>
    </div>
</form>
