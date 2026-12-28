<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Start a Count') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('stocktakes.store') }}" class="bg-white shadow sm:rounded-lg p-6 space-y-4">
                @csrf

                <p class="text-sm text-gray-600">
                    The system quantities are frozen when you start. Try not to move stock here until the count is finished.
                </p>

                <div>
                    <x-input-label for="warehouse_id" value="Warehouse" />
                    <select id="warehouse_id" name="warehouse_id" required class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">Select a warehouse</option>
                        @foreach ($warehouses as $w)
                            <option value="{{ $w->id }}" @selected(old('warehouse_id') == $w->id)>{{ $w->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('warehouse_id')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="location_id" value="Storage location" />
                    <select id="location_id" name="location_id" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">
                        <option value="">Whole warehouse (counts each batch)</option>
                        @foreach ($warehouses as $w)
                            <optgroup label="{{ $w->name }}">
                                @foreach ($w->locations as $location)
                                    <option value="{{ $location->id }}" @selected(old('location_id') == $location->id)>{{ $location->label() }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-500">A single location is counted by product, because batches do not record a location.</p>
                    <x-input-error :messages="$errors->get('location_id')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="notes" value="Notes (optional)" />
                    <textarea id="notes" name="notes" rows="3" maxlength="1000" class="block mt-1 w-full border-gray-300 rounded-md shadow-sm">{{ old('notes') }}</textarea>
                    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                </div>

                <div class="flex items-center gap-4">
                    <x-primary-button>Start count</x-primary-button>
                    <a href="{{ route('stocktakes.index') }}" class="text-sm text-gray-600 underline">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
