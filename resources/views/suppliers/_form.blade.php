{{-- Shared by create + edit. Expects: $supplier, $action, $method ('POST' or 'PUT'), $submitLabel --}}
<form method="POST" action="{{ $action }}" class="space-y-6">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div>
        <x-input-label for="name" value="Supplier name *" />
        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $supplier->name)" required autofocus />
        <x-input-error :messages="$errors->get('name')" class="mt-2" />
    </div>

    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
        <div>
            <x-input-label for="contact_person" value="Contact person *" />
            <x-text-input id="contact_person" name="contact_person" type="text" class="mt-1 block w-full" :value="old('contact_person', $supplier->contact_person)" required />
            <x-input-error :messages="$errors->get('contact_person')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="phone" value="Phone *" />
            <x-text-input id="phone" name="phone" type="text" class="mt-1 block w-full" :value="old('phone', $supplier->phone)" required />
            <x-input-error :messages="$errors->get('phone')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="email" value="Email *" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $supplier->email)" required />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="lead_time_days" value="Lead time (days) *" />
            <x-text-input id="lead_time_days" name="lead_time_days" type="number" min="0" step="1" class="mt-1 block w-full" :value="old('lead_time_days', $supplier->lead_time_days ?? 0)" required />
            <x-input-error :messages="$errors->get('lead_time_days')" class="mt-2" />
        </div>
    </div>

    <div>
        <x-input-label for="payment_terms" value="Payment terms" />
        <x-text-input id="payment_terms" name="payment_terms" type="text" class="mt-1 block w-full" placeholder="e.g. Net 30" :value="old('payment_terms', $supplier->payment_terms)" />
        <x-input-error :messages="$errors->get('payment_terms')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="address" value="Address" />
        <textarea id="address" name="address" rows="3" class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">{{ old('address', $supplier->address) }}</textarea>
        <x-input-error :messages="$errors->get('address')" class="mt-2" />
    </div>

    <div>
        <x-input-label for="status" value="Status" />
        <select id="status" name="status" class="mt-1 block w-full sm:w-48 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
            @foreach (['active' => 'Active', 'inactive' => 'Inactive'] as $value => $label)
                <option value="{{ $value }}" @selected(old('status', $supplier->status) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('status')" class="mt-2" />
    </div>

    <div class="flex items-center gap-3">
        <x-primary-button>{{ $submitLabel }}</x-primary-button>
        <a href="{{ $supplier->exists ? route('suppliers.show', $supplier) : route('suppliers.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancel</a>
    </div>
</form>
