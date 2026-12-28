@php($nav = __('site.nav'))
<aside aria-label="{{ __('site.offer.0') }}">
    <a href="{{ route('pricing') }}" class="on-dark bg-dark block text-white">
        <span class="max-w-page text-small mx-auto flex min-h-11 items-center justify-center gap-3 px-5 py-1.5"><span class="bg-bright text-dark rounded-full px-2.5 py-0.5 font-semibold">{{ __('site.offer.0') }}</span>{{ __('site.offer.1') }}<x-site.arrow /></span>
    </a>
</aside>
<header class="border-line bg-page/94 sticky top-0 z-20 border-b">
    <div class="max-w-page mx-auto flex h-17 items-center justify-between gap-4 px-5 md:px-10">
        <a href="{{ route('home') }}" class="flex min-h-11 items-center"><x-site.logo /></a>
        <nav aria-label="{{ $nav['label'] }}" class="text-nav hidden items-center font-medium lg:flex">
            <div data-menu-area class="relative">
                <button type="button" data-menu aria-expanded="false" aria-controls="menu-product" class="hover:text-teal-dark group flex min-h-11 items-center gap-1 px-3">{{ $nav['product'] }}<x-icon name="down" class="size-4 transition-transform group-aria-expanded:rotate-180" /></button>
                <div id="menu-product" hidden class="appear border-line shadow-card rounded-card absolute top-full -left-24 mt-2 grid w-4xl grid-cols-3 gap-6 border bg-white p-6">
                    @foreach ($nav['groups'] as [$group, $links])
                        <div>
                            <p class="text-soft text-small mb-2 px-2">{{ $group }}</p>
                            <ul>@foreach ($links as $id => $link)<li><x-site.menu-link :id="$id" :link="$link" /></li>@endforeach</ul>
                        </div>
                    @endforeach
                </div>
            </div>
            @foreach ($nav['links'] as $id => $word)<a href="{{ App\Support\Site::link($id) }}" class="hover:text-teal-dark flex min-h-11 items-center px-3">{{ $word }}</a>@endforeach
            <div data-menu-area class="relative">
                <button type="button" data-menu aria-expanded="false" aria-controls="menu-help" class="hover:text-teal-dark group flex min-h-11 items-center gap-1 px-3">{{ $nav['help'] }}<x-icon name="down" class="size-4 transition-transform group-aria-expanded:rotate-180" /></button>
                <ul id="menu-help" hidden class="appear border-line shadow-card rounded-card absolute top-full left-0 mt-2 w-80 border bg-white p-4">
                    @foreach ($nav['help_links'] as $id => $link)<li><x-site.menu-link :id="$id" :link="$link" /></li>@endforeach
                </ul>
            </div>
        </nav>
        <div class="flex items-center gap-2">
            <x-site.button variant="second" size="header" href="#contact" class="max-xl:hidden">{{ __('site.contact') }}</x-site.button>
            @auth('web')
                <x-site.button size="header" :href="route('home')">{{ __('site.space') }}</x-site.button>
            @else
                <x-site.button variant="second" size="header" :href="route('login')" class="max-lg:hidden">{{ __('site.login') }}</x-site.button>
                <x-site.button size="header" :href="route('register')">{{ __('site.start') }}</x-site.button>
            @endauth
            <button type="button" data-open="site-menu" aria-haspopup="dialog" aria-label="{{ $nav['open'] }}" class="flex size-11 items-center justify-center lg:hidden"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M4 8h16M4 16h16"/></svg></button>
        </div>
    </div>
</header>
<dialog id="site-menu" aria-label="{{ $nav['menu'] }}" class="bg-page text-ink m-0 h-dvh max-h-none w-full max-w-none">
    <div class="flex h-full flex-col">
        <div class="border-line flex h-17 shrink-0 items-center justify-between border-b px-5">
            <x-site.logo />
            <button type="button" data-close aria-label="{{ $nav['close'] }}" class="flex size-11 items-center justify-center"><x-icon name="cross" /></button>
        </div>
        <nav aria-label="{{ $nav['label'] }}" class="flex-1 overflow-y-auto px-5">
            @foreach ([...$nav['groups'], [$nav['help'], $nav['help_links']]] as [$group, $links])
                <details name="site-menu" class="group border-line border-b">
                    <summary class="text-lead flex min-h-14 items-center justify-between font-medium">{{ $group }}<x-icon name="down" class="size-5 transition-transform group-open:rotate-180" /></summary>
                    <ul class="pb-3">@foreach ($links as $id => $link)<li><x-site.menu-link :id="$id" :link="$link" /></li>@endforeach</ul>
                </details>
            @endforeach
            @foreach ($nav['links'] as $id => $word)<a href="{{ App\Support\Site::link($id) }}" class="border-line text-lead flex min-h-14 items-center border-b font-medium">{{ $word }}</a>@endforeach
        </nav>
        <div class="border-line grid shrink-0 grid-cols-2 gap-3 border-t bg-white p-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">
            <x-site.button variant="second" :href="route('login')">{{ __('site.login') }}</x-site.button>
            <x-site.button :href="route('register')">{{ __('site.start') }}</x-site.button>
        </div>
    </div>
</dialog>
