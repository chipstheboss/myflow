{{-- nav: true for the sellers' menu, "admin" when the page draws the admin's. Without it: one task at a time, as in the setup.
     split: the pages to log in or sign up, beside a drawing. Its words are in ui.entry. --}}
@props(['title', 'nav' => false, 'action' => null, 'wide' => false, 'split' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a href="#content" class="bg-brand rounded-control sr-only text-white focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-20 focus:px-4 focus:py-3">{{ __('ui.skip') }}</a>
    @if ($nav === true)
        <x-nav />
    @endif
    @if ($split)<div class="grid min-h-dvh lg:grid-cols-2"><x-entry :words="$split" />@endif
    <div @class(['bg-card' => $split, 'pb-[calc(var(--spacing-bar)+1.5rem)] md:pl-side md:pb-10' => $nav])>
        <div @class(['mx-auto flex flex-col px-4 md:px-8', 'max-w-lg' => ! $nav && ! $wide, 'max-w-3xl' => $nav && ! $wide, 'max-w-7xl' => $wide, 'min-h-dvh pb-10' => ! $nav])>
            <header @class(['flex min-h-16 items-center justify-between gap-4', 'md:hidden' => $nav])>
                @if ($split)<a href="{{ route('home') }}" class="min-h-touch flex items-center lg:hidden"><x-logo /></a><x-button variant="quiet" class="lg:ml-auto" :href="route('home')">{{ __('ui.entry.back') }}</x-button>@else<x-logo />@endif
                {{ $action }}
            </header>
            <main id="content" tabindex="-1" @class(['gap-section flex flex-1 flex-col outline-none', 'md:pt-10' => $nav, 'justify-center' => $split])>{{ $slot }}</main>
        </div>
    </div>
    @if ($split)</div>@endif
    <dialog id="problem" aria-labelledby="problem-title" class="bg-card text-ink shadow-window sm:rounded-card max-sm:rounded-t-card m-auto w-full max-w-none max-sm:mb-0 sm:max-w-md">
        <div class="p-6">
            <h2 id="problem-title" class="text-lead font-semibold">{{ __('ui.problem.title') }}</h2>
            @foreach (['expired', 'busy', 'server', 'offline'] as $problem)
                <p data-problem="{{ $problem }}" class="text-soft mt-2" hidden>{{ __("ui.problem.$problem") }}</p>
            @endforeach
            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <x-button variant="second" class="sm:min-w-0!" data-close>{{ __('ui.close') }}</x-button>
                <x-button class="sm:min-w-0!" onclick="location.reload()">{{ __('ui.reload') }}</x-button>
            </div>
        </div>
    </dialog>
</body>
</html>
