{{-- Beside the forms to log in or sign up, on wide screens only: what MyFlow does, in three small cards. --}}
@props(['words'])
<aside aria-label="{{ config('app.name') }}" class="from-mint to-brand-pale border-line flex flex-col justify-between gap-10 border-r bg-linear-to-br p-10 max-lg:hidden xl:p-14">
    <a href="{{ route('home') }}" class="min-h-touch flex items-center self-start"><x-logo /></a>
    <div>
        <p class="text-display max-w-md font-semibold text-balance">{{ __("ui.entry.$words.title") }}</p>
        <ul class="mt-10 flex max-w-sm flex-col gap-4">
            @foreach (__("ui.entry.$words.cards") as $i => [$icon, $title, $text])
                <li class="bg-card rounded-card shadow-window flex items-center gap-4 p-4 {{ ['', 'translate-x-8', 'translate-x-16'][$i] }}"><span class="bg-brand-pale text-brand flex size-11 shrink-0 items-center justify-center rounded-full"><x-icon :name="$icon" /></span><div><p class="font-semibold">{{ $title }}</p><p class="text-soft text-small">{{ $text }}</p></div></li>
            @endforeach
        </ul>
    </div>
    <p class="text-small max-w-sm">{{ __("ui.entry.$words.note") }}</p>
</aside>
