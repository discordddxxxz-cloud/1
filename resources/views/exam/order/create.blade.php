<x-exam-layout>
    <h1 class="text-xl font-semibold mb-3">Подача заявки</h1>

    <div class="p-3 border rounded bg-gray-50">
    <div class="text-sm text-gray-600">Вы выбрали:</div>
    <div class="font-semibold">{{ $item->title ?? ('#' . $item->id) }}</div>
</div>

    <form method="POST" action="{{ route('exam.order.store', $item) }}" class="bg-white border rounded p-4 space-y-3">
        @csrf

        <div>
    <label class="block text-sm mb-1">Date</label>
    <input name="date" type="date" value="{{ old('date') }}" class="w-full border rounded p-2">
    @error('date') <div class="text-red-600 text-sm">{{ $message }}</div> @enderror
</div>

<div>
    <label class="block text-sm mb-1">Time</label>
    <input name="time" type="time" value="{{ old('time') }}" class="w-full border rounded p-2">
    @error('time') <div class="text-red-600 text-sm">{{ $message }}</div> @enderror
</div>

<div>
    <label class="block text-sm mb-1">Способ оплаты</label>
    <select name="payment" class="w-full border rounded p-2">
        @foreach(config('exam.payments', []) as $p)
            <option value="{{ $p }}" @selected(old('payment') == $p)>{{ $p }}</option>
        @endforeach
    </select>
    @error('payment') <div class="text-red-600 text-sm">{{ $message }}</div> @enderror
    <div class="text-xs text-gray-500 mt-1">Варианты: {{ implode(', ', config('exam.payments', [])) }}</div>
</div>

<div>
    <label class="block text-sm mb-1">Count</label>
    <input name="count" type="number" min="1" value="{{ old('count', 1) }}" class="w-full border rounded p-2">
    @error('count') <div class="text-red-600 text-sm">{{ $message }}</div> @enderror
</div>

        <button class="px-4 py-2 rounded bg-black text-white">Отправить</button>
    </form>
</x-exam-layout>