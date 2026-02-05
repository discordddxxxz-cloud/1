<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">

                    <form method="POST" action="{{ route('tour.store') }}" class="flex flex-col gpa-2">
                        @csrf

                        <p>{{ $tour->title }}</p>
                        <p>{{ $tour->cost }}</p>

                        <div class="mt-4">
                            <x-input-label for="count" :value="__('Количество человек')" />
                            <x-text-input id="count" class="block mt-1 w-full" type="number" name="count" :value="old('count')" required autocomplete="count" />
                            <x-input-error :messages="$errors->get('count')" class="mt-2" />
                        </div>
                        <input type="hidden" name="tour_id" value="{{ $tour->id }}">

                        <x-primary-button class="ms-4">
                            {{ __('Создать') }}
                        </x-primary-button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>