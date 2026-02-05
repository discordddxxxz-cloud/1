<x-exam-layout>
    <h1 class="text-xl font-semibold mb-3">Админ-панель</h1>

    <div class="bg-white border rounded p-3">
        @if($orders->isEmpty())
            <p>Заявок нет.</p>
        @else
            <table class="w-full text-sm">
                <thead>
                <tr class="text-left border-b">
                    <th class="py-2">ID</th>
                    <th class="py-2">User ID</th>
                    <th class="py-2">Кол-во</th>
                    <th class="py-2">Создано</th>
                </tr>
                </thead>
                <tbody>
                @foreach($orders as $o)
                    <tr class="border-b">
                        <td class="py-2">{{ $o->id }}</td>
                        <td class="py-2">{{ $o->user_id }}</td>
                        <td class="py-2">{{ $o->count ?? '-' }}</td>
                        <td class="py-2">{{ $o->created_at?->format('d.m.Y H:i') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-exam-layout>