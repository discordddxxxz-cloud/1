<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Каталог + заявки</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-100 text-gray-900">
<div class="max-w-7xl mx-auto p-4">
    <div class="grid grid-cols-12 gap-4">
        <aside class="col-span-12 md:col-span-3">
            <div class="bg-white border rounded p-4">
                <div class="font-semibold text-lg mb-3">Каталог + заявки</div>
                <div class="space-y-2 text-sm">
                    <a class="underline block" href="{{ route('exam.home') }}">Главная</a>
                    @auth
                        <a class="underline block" href="{{ route('exam.dashboard') }}">ЛК</a>
                        <a class="underline block" href="{{ route('exam.admin') }}">Админ</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="underline">Выйти</button>
                        </form>
                    @else
                        <a class="underline block" href="{{ route('login') }}">Вход</a>
                        <a class="underline block" href="{{ route('register') }}">Регистрация</a>
                    @endauth
                </div>
            </div>
        </aside>
        <main class="col-span-12 md:col-span-9">
            @if(session('success'))
                <div class="p-3 mb-3 bg-green-100 border border-green-200 rounded">{{ session('success') }}</div>
            @endif
            <div class="bg-white border rounded p-4">
                {{ $slot }}
            </div>
        </main>
    </div>
</div>
</body>
</html>