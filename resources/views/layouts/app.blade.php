<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? '' }} · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div class="mx-auto flex min-h-dvh max-w-lg flex-col px-4 pb-10">
        <header class="flex min-h-16 items-center justify-between gap-4">
            <span class="flex items-center gap-2 text-lg font-bold">
                <span aria-hidden="true" class="bg-sun inline-block size-3 rounded-full"></span>{{ config('app.name') }}
            </span>
            @auth
                @if (request()->routeIs('home'))
                    <form method="POST" action="{{ route('logout') }}">@csrf
                        <button class="btn-link">{{ __('auth.logout') }}</button>
                    </form>
                @else
                    <a class="btn-link" href="{{ route('home') }}">{{ __('setup.later') }}</a>
                @endif
            @endauth
        </header>
        <main class="flex flex-1 flex-col">{{ $slot }}</main>
    </div>
</body>
</html>
