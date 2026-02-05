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
                    Ваши заказы:

                    @foreach ($orders as $order )
                    <div class="flex flex-col gap-2 p-4 border border-black/40 mb-4 rounded-2xl">
                        <p>ФИО: {{ $order->user->lastname }} {{ $order->user->name }} {{ $order->user->middlename }}</p>
                        <p>Количество участников: {{ $order->count }}</p>
                        <p>Дата: {{ $order->tour->date }}</p>
                        <p>Название: {{ $order->tour->title }}</p>
                        <p>Цена тура: {{ $order->count}} &#8381;</p>
                        <p>Итоговая цена: {{ $order->count * $order->tour->cost }} &#8381;</p>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-app-layout>