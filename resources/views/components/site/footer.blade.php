@php($words = __('site.footer'))
<footer class="on-dark bg-night text-white">
    <div class="max-w-page mx-auto grid gap-12 px-5 py-16 md:grid-cols-2 md:px-10 lg:grid-cols-5">
        <div id="contact" class="lg:col-span-2">
            <x-site.logo />
            <p class="text-night-soft mt-4 max-w-xs">{{ $words['tagline'] }}</p>
            <h2 class="mt-8 font-semibold">{{ $words['contact'] }}</h2>
            <dl class="text-small mt-3 flex flex-col gap-3">
                @foreach (['sales', 'support', 'email', 'hours'] as $key)<div class="flex flex-wrap items-center gap-x-3 gap-y-1"><dt class="text-night-soft w-16">{{ $words[$key] }}</dt><dd><x-site.todo :name="$key" /></dd></div>@endforeach
            </dl>
        </div>
        @foreach (__('site.nav.groups') as [$group, $links])
            <div>
                <h2 class="font-semibold">{{ $group }}</h2>
                <ul class="mt-2">@foreach ($loop->last ? [...$links, 'tarifs' => [null, __('site.nav.links.tarifs')]] : $links as $id => $link)<li><a href="{{ App\Support\Site::link($id) }}" class="text-night-soft flex min-h-11 items-center hover:text-white">{{ $link[1] }}</a></li>@endforeach</ul>
            </div>
        @endforeach
    </div>
    <div class="border-night-line border-t">
        <div class="max-w-page text-night-soft text-small mx-auto flex flex-wrap items-center justify-between gap-4 px-5 py-5 pr-24 md:px-10 md:pr-24"><p>{{ __('site.footer.copyright', ['year' => now()->year]) }}</p><x-site.todo name="legal" /></div>
    </div>
    <a href="#contact" aria-label="{{ __('site.contact') }}" class="bg-teal hover:bg-teal-dark shadow-card fixed right-5 bottom-5 z-10 flex size-15 items-center justify-center rounded-full text-white transition-colors"><x-icon name="message" class="size-7" /></a>
</footer>
