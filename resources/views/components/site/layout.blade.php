{{-- Pages of the public website. The app has its own layout, x-layout. --}}
@props(['title', 'description'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="{{ $description }}">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @vite(['resources/css/site.css', 'resources/js/site.js'])
</head>
<body>
    <a href="#content" class="bg-dark rounded-control sr-only text-white focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-30 focus:px-4 focus:py-3">{{ __('ui.skip') }}</a>
    <x-site.header />
    <main id="content" tabindex="-1" class="outline-none">{{ $slot }}</main>
    <x-site.footer />
</body>
</html>
