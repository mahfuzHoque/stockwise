<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Edit Approval Threshold</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-xl mx-auto sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('approval-thresholds.update', $threshold) }}" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-6">
                @csrf @method('PUT')

                <div>
                    <x-input-label for="min_amount" value="Minimum amount" />
                    <x-text-input id="min_amount" name="min_amount" type="number" step="0.01" min="0" class="mt-1 block w-full" :value="old('min_amount', $threshold->min_amount)" required autofocus />
                    <x-input-error :messages="$errors->get('min_amount')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="required_role" value="Required role" />
                    <select id="required_role" name="required_role" required class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                        @foreach (\App\Models\Procurement\ApprovalThreshold::ROLES as $value => $label)
                            <option value="{{ $value }}" @selected(old('required_role', $threshold->required_role) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('required_role')" class="mt-2" />
                </div>

                <div class="flex items-center gap-3">
                    <x-primary-button>Save changes</x-primary-button>
                    <a href="{{ route('approval-thresholds.index') }}" class="text-sm text-gray-600 hover:text-gray-900">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
