<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Каталог + заявки</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 text-slate-50">
<div class="max-w-6xl mx-auto p-4">
    <div class="rounded-2xl bg-slate-900 border border-slate-800 p-4">
        <nav class="flex items-center justify-between">
            <a href="{{ route('exam.home') }}" class="font-semibold text-lg">Каталог + заявки</a>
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
        </nav>

        @if(session('success'))
            <div class="p-3 mt-4 bg-emerald-950 border border-emerald-900 rounded">{{ session('success') }}</div>
        @endif

        <div class="py-4">
            {{ $slot }}
        </div>
    </div>
</div>
</body>
</html>