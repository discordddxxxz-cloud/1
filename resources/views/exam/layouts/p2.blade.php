<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Каталог + заявки</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white text-gray-900">
<header class="border-b">
    <div class="max-w-6xl mx-auto p-4 flex items-center justify-between">
        <a href="{{ route('exam.home') }}" class="font-bold text-xl">Каталог + заявки</a>
        <div class="flex gap-4 text-sm">
            @auth
                <a class="underline" href="{{ route('exam.dashboard') }}">ЛК</a>
                <a class="underline" href="{{ route('exam.admin') }}">Админ</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="underline">Выйти</button>
                </form>
            @else
                <a class="underline" href="{{ route('login') }}">Вход</a>
                <a class="underline" href="{{ route('register') }}">Регистрация</a>
            @endauth
        </div>
    </div>
</header>

<main class="max-w-6xl mx-auto p-4">
    @if(session('success'))
        <div class="p-3 mb-3 bg-green-100 border border-green-200 rounded">{{ session('success') }}</div>
    @endif
    {{ $slot }}
</main>
</body>
</html>