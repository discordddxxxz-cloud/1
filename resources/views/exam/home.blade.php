<x-exam-layout>
    <h1 class="text-2xl font-semibold mb-4">Каталог + заявки</h1>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach(\App\Models\Furniture::query()->get() as $it)
            <div class="border rounded p-4 bg-white">
                <div class="font-semibold">{{ $it->title ?? ('#' . $it->id) }}</div>
                <div class="text-sm text-gray-600">Цена: {{ $it->price }}</div>

                <div class="mt-3">
                    @auth
                        <a class="inline-block px-3 py-2 rounded bg-black text-white text-sm"
                           href="{{ route('exam.order.create', $it) }}">
                            Оформить
                        </a>
                    @else
                        <a class="underline text-sm" href="{{ route('login') }}">Войти, чтобы оформить</a>
                    @endauth
                </div>
            </div>
        @endforeach
    </div>
</x-exam-layout>