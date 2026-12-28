@php($s = __('site'))
@php($real = app(\App\Couriers\Couriers::class)->real())
@php($soon = \App\Couriers\Couriers::soon())
@php($s['faq']['list']['livreurs'][1] = __('site.couriers.answer', ['ready' => implode(', ', $real), 'soon' => implode(', ', $soon)]))
<x-site.layout :title="$s['title']" :description="$s['description']">
    <x-site.section>
        <div class="flex flex-col items-center gap-8 text-center">
            <x-site.heading :eyebrow="$s['hero']['eyebrow']" :title="$s['hero']['title']" :lead="$s['hero']['lead']" :level="1" center />
            <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                <x-site.button size="hero" arrow :href="route('register')">{{ $s['hero']['button'] }}</x-site.button>
                <x-site.button variant="second" size="hero" :href="route('pricing')">{{ $s['hero']['prices'] }}</x-site.button>
            </div>
            <p class="text-soft flex flex-wrap items-center justify-center gap-x-2">{{ $s['hero']['client'] }} <x-site.button variant="link" :href="route('login')">{{ $s['login'] }}</x-site.button><span aria-hidden="true">·</span><x-site.button variant="link" href="#probleme">{{ $s['hero']['more'] }}</x-site.button></p>
            <ul class="text-nav flex flex-col gap-x-6 gap-y-2 text-left sm:flex-row sm:flex-wrap sm:justify-center">
                @foreach ($s['hero']['checks'] as $check)<li class="flex items-center gap-2"><x-icon name="check" class="text-teal size-5" />{{ $check }}</li>@endforeach
            </ul>
        </div>
    </x-site.section>

    <x-site.section id="probleme" :pad="false">
        <div class="px-5 py-16 md:px-10 lg:py-24"><x-site.heading :eyebrow="$s['problem']['eyebrow']" :title="$s['problem']['title']" :lead="$s['problem']['lead']" /></div>
        <ul class="bg-line border-line grid gap-px border-t sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($s['problem']['cells'] as [$icon, $title, $text])<li class="bg-page p-6 md:p-8"><span class="bg-bad-pale text-bad rounded-control flex size-11 items-center justify-center"><x-icon :name="$icon" /></span><h3 class="mt-5 font-semibold">{{ $title }}</h3><p class="text-soft mt-1">{{ $text }}</p></li>@endforeach
        </ul>
    </x-site.section>

    <x-site.section id="solution">
        <x-site.heading :eyebrow="$s['solution']['eyebrow']" :title="$s['solution']['title']" :lead="$s['solution']['lead']" />
        <ol class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($s['solution']['steps'] as [$icon, $title, $text])<li class="border-teal border-t-2 pt-5"><x-icon :name="$icon" class="text-teal" /><h3 class="mt-3 font-semibold">{{ $title }}</h3><p class="text-soft mt-1">{{ $text }}</p></li>@endforeach
        </ol>
    </x-site.section>

    <x-site.section :pad="false">
        <div class="bg-mint-1 px-4 py-8 md:px-12 md:py-14">
            <picture>
                <source media="(min-width: 640px)" srcset="/site/accueil.webp" width="2000" height="1208">
                <img src="/site/accueil-telephone.webp" width="750" height="1240" alt="{{ $s['hero']['image'] }}" class="border-line shadow-card rounded-card mx-auto h-auto w-full border max-sm:max-w-80">
            </picture>
            <p class="mt-5 text-center"><x-site.todo name="video" /></p>
        </div>
        <div class="border-line divide-line grid border-t max-md:divide-y md:grid-cols-4 md:divide-x">
            <p class="text-soft px-5 py-5 md:px-10">{{ $s['hero']['works_with'] }}</p>
            @foreach ($s['hero']['sources'] as [$icon, $word])<p class="flex items-center gap-3 px-5 py-5 font-medium"><x-icon :name="$icon" class="text-teal" />{{ $word }}</p>@endforeach
        </div>
    </x-site.section>

    <x-site.section id="formules" :pad="false">
        <div class="flex flex-col items-start justify-between gap-6 px-5 py-16 md:px-10 lg:flex-row lg:items-end"><x-site.heading :eyebrow="$s['pricing']['eyebrow']" :title="$s['pricing']['heading']" :lead="$s['pricing']['lead']" /><x-site.button variant="link" arrow :href="route('pricing')" class="shrink-0">{{ $s['pricing']['details'] }}</x-site.button></div>
        <div class="border-line border-t"><x-site.packs /></div>
    </x-site.section>

    <x-site.section :pad="false">
        <h2 class="text-soft border-line text-body border-b px-5 py-4 text-center font-normal">{{ $s['customers'] }}</h2>
        <ul class="bg-line grid grid-cols-2 gap-px lg:grid-cols-4">
            @for ($i = 0; $i < 4; $i++)<li class="bg-page flex min-h-24 items-center justify-center p-4 text-center"><x-site.todo name="customer" /></li>@endfor
        </ul>
    </x-site.section>

    <x-site.section id="messages">
        <x-site.heading :eyebrow="$s['chats']['eyebrow']" :title="$s['chats']['title']" :lead="$s['chats']['lead']" />
        <div class="mt-12 grid gap-5 lg:grid-cols-3">
            @foreach ($s['chats']['cards'] as $i => $chat)
                <article class="{{ ['bg-mint-1', 'bg-aqua', 'bg-mint-2'][$i] }} rounded-card flex flex-col p-5" data-rise>
                    <h3 class="text-h3">{{ $chat['title'] }}</h3>
                    <p class="mt-1 mb-5">{{ $chat['text'] }}</p>
                    <x-site.chat :chat="$chat" />
                </article>
            @endforeach
        </div>
    </x-site.section>

    <x-site.section dark>
        <div class="grid items-center gap-14 lg:grid-cols-2">
            <div>
                <x-site.heading :eyebrow="$s['engine']['eyebrow']" :title="$s['engine']['title']" dark />
                <ul class="mt-10 flex flex-col gap-7">
                    @foreach ($s['engine']['points'] as [$icon, $title, $text])
                        <li class="flex gap-4" data-rise><x-icon :name="$icon" class="text-bright" /><div><h3 class="font-semibold">{{ $title }}</h3><p class="text-night-soft mt-1">{{ $text }}</p></div></li>
                    @endforeach
                </ul>
            </div>
            <div class="relative mx-auto aspect-square w-full max-w-md" data-rise>
                <svg viewBox="0 0 100 100" class="text-teal absolute inset-0 size-full" fill="none" stroke="currentColor" stroke-width="0.4" aria-hidden="true"><path stroke-dasharray="1.5 1.5" d="M50 50V11M50 50 84 30M50 50 84 70M50 50V89M50 50 16 70M50 50 16 30"/></svg>
                <p class="absolute top-1/2 left-1/2 flex w-36 -translate-1/2 flex-col items-center gap-2 text-center font-semibold"><span class="bg-teal rounded-card flex size-18 items-center justify-center"><x-icon name="route" class="size-9" /></span><span class="bg-night px-1">{{ $s['engine']['center'] }}</span></p>
                @foreach ($s['engine']['around'] as $i => [$icon, $word])
                    <p class="text-small text-night-soft absolute flex w-28 -translate-1/2 flex-col items-center gap-2 text-center {{ ['top-[11%] left-1/2', 'top-[30%] left-[84%]', 'top-[70%] left-[84%]', 'top-[89%] left-1/2', 'top-[70%] left-[16%]', 'top-[30%] left-[16%]'][$i] }}"><span class="border-night-line bg-dark text-bright flex size-13 items-center justify-center rounded-full border"><x-icon :name="$icon" /></span><span class="bg-night px-1">{{ $word }}</span></p>
                @endforeach
            </div>
        </div>
    </x-site.section>

    <x-site.section id="essai">
        <x-site.heading :eyebrow="$s['steps']['eyebrow']" :title="$s['steps']['title']" />
        <div role="tablist" aria-label="{{ $s['steps']['eyebrow'] }}" class="bg-line border-line mt-12 grid grid-cols-2 gap-px border lg:grid-cols-4">
            @foreach ($s['steps']['tabs'] as $i => $tab)
                <button type="button" role="tab" id="step-{{ $i }}" aria-controls="step-panel-{{ $i }}" aria-selected="{{ $i ? 'false' : 'true' }}" tabindex="{{ $i ? -1 : 0 }}" class="bg-page aria-selected:bg-mint-2 text-soft aria-selected:text-ink flex min-h-14 items-center gap-3 px-4 py-3 text-left font-semibold transition-colors focus-visible:z-1"><span class="text-teal-dark text-small">0{{ $i + 1 }}</span>{{ $tab[0] }}</button>
            @endforeach
        </div>
        @foreach ($s['steps']['tabs'] as $i => [, $title, $text, $checks, $drawing])
            <div role="tabpanel" id="step-panel-{{ $i }}" aria-labelledby="step-{{ $i }}" @if ($i) hidden @endif class="appear border-line grid border border-t-0 lg:grid-cols-2">
                <div class="flex flex-col gap-5 p-6 md:p-10"><h3 class="text-h3">{{ $title }}</h3><p class="text-soft">{{ $text }}</p><x-site.checks :items="$checks" /></div>
                <ol class="bg-mint-2 flex flex-col justify-center p-6 md:p-10">
                    @foreach (array_slice($drawing, 1) as $line)
                        <li class="shadow-card rounded-card flex items-center gap-3 bg-white p-4 font-medium"><span class="bg-mint-1 text-teal-dark flex size-9 shrink-0 items-center justify-center rounded-full"><x-icon :name="$loop->first ? $drawing[0] : 'check'" class="size-5" /></span>{{ $line }}</li>
                        @unless ($loop->last)<li aria-hidden="true" class="bg-teal ml-8 h-5 w-px"></li>@endunless
                    @endforeach
                </ol>
            </div>
        @endforeach
        <div class="mt-8 flex flex-col gap-x-6 gap-y-2 sm:flex-row"><x-site.button :href="route('register')">{{ $s['steps']['button'] }}</x-site.button><x-site.button variant="link" arrow href="#automatisations">{{ $s['steps']['link'] }}</x-site.button></div>
    </x-site.section>

    <x-site.feature :words="$s['sheet']" panel="bg-aqua">
        <div class="flex flex-col gap-x-6 gap-y-2 sm:flex-row"><x-site.button :href="route('register')">{{ $s['sheet']['button'] }}</x-site.button><x-site.button variant="link" arrow href="#fichier">{{ $s['sheet']['link'] }}</x-site.button></div>
        <x-slot:visual>
            <div class="shadow-card rounded-card overflow-hidden bg-white lg:-rotate-1">
                <p class="border-line text-small text-soft flex items-center justify-between gap-3 border-b px-4 py-3"><span>{{ $s['sheet']['file'] }}</span><span>{{ $s['example'] }}</span></p>
                <div class="overflow-x-auto" tabindex="0" role="region" aria-label="{{ $s['sheet']['file'] }}">
                    <table class="text-small w-full text-left whitespace-nowrap">
                        <thead class="bg-muted"><tr>@foreach ($s['sheet']['columns'] as $word)<th scope="col" class="border-line border-r px-3 py-2 font-medium">{{ $word }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($s['sheet']['rows'] as $i => $row)
                                <tr class="border-line border-t">@foreach ($row as $j => $cell)<td @class(['border-line h-11 border-r px-3', 'bg-wait-pale text-wait' => $j === 2 && $i === 0, 'bg-bad-pale text-bad' => ($cell === '') || ($i === 2 && $j === 3)])>{{ $cell }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </x-slot:visual>
    </x-site.feature>
    <x-site.section :pad="false">
        <ul class="bg-line grid gap-px sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($s['sheet']['cells'] as [$icon, $title, $text])<li class="bg-page p-6 md:p-8"><x-icon :name="$icon" class="text-teal" /><h3 class="mt-4 font-semibold">{{ $title }}</h3><p class="text-soft mt-1">{{ $text }}</p></li>@endforeach
        </ul>
    </x-site.section>

    <x-site.feature id="confirmation" :words="$s['confirmation']" panel="bg-mint-1" flip>
        <p class="bg-muted rounded-card px-4 py-3">{{ $s['confirmation']['note'] }}</p>
        <x-slot:visual>
            <figure class="relative mx-auto max-w-md">
                <img src="/site/etapes-extrait.webp" width="1000" height="966" loading="lazy" alt="{{ $s['confirmation']['image'] }}" class="border-line shadow-card rounded-card h-auto w-full border">
                <button type="button" data-open="board" aria-haspopup="dialog" aria-label="{{ $s['confirmation']['expand'] }}" class="border-edge hover:bg-muted rounded-control absolute top-3 right-3 flex size-11 items-center justify-center border bg-white"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7"/></svg></button>
                <figcaption class="mt-3 text-small">{{ $s['example'] }}</figcaption>
            </figure>
        </x-slot:visual>
    </x-site.feature>
    <dialog id="board" aria-label="{{ $s['confirmation']['image'] }}" class="rounded-card m-auto max-h-[92dvh] max-w-[96vw] overflow-auto bg-white">
        <div class="sticky top-0 left-0 flex justify-end bg-white p-2"><button type="button" data-close aria-label="{{ $s['confirmation']['shrink'] }}" class="flex size-11 items-center justify-center"><x-icon name="cross" /></button></div>
        <img src="/site/etapes.webp" width="1500" height="851" loading="lazy" alt="{{ $s['confirmation']['image'] }}" class="h-auto w-375 max-w-none">
    </dialog>

    <x-site.feature id="expedition" :words="$s['shipping']" panel="bg-mint-2">
        <ul class="bg-line border-line grid grid-cols-1 gap-px border sm:grid-cols-2">@foreach ($real as $code => $name)<li class="bg-page flex min-h-16 items-center justify-center p-3"><img src="{{ \App\Couriers\Couriers::logo($code) }}" alt="{{ $name }}" loading="lazy" class="max-h-12 max-w-32 object-contain"></li>@endforeach</ul>
        <x-site.button variant="link" arrow href="#connexions" class="self-start">{{ $s['shipping']['link'] }}</x-site.button>
        <x-slot:visual>
            <div class="mx-auto flex max-w-md flex-col gap-4">
                <div class="shadow-card rounded-card bg-white p-5">
                    <p class="mb-3 flex justify-between gap-3 font-semibold">{{ $s['shipping']['route_title'] }}<span class="text-soft text-small font-normal">{{ $s['example'] }}</span></p>
                    <ul>@foreach ($s['shipping']['route'] as [$city, $courier])<li class="border-line flex items-center justify-between gap-3 border-t py-3"><span class="flex items-center gap-2"><x-icon name="pin" class="text-teal size-5" />{{ $city }}</span><span class="text-soft">{{ $courier }}</span></li>@endforeach</ul>
                </div>
                <div class="bg-dark shadow-card rounded-card flex items-center gap-4 p-5 text-white"><x-icon name="box" class="text-bright size-8" /><div><p class="font-semibold">{{ $s['shipping']['parcel'][0] }}</p><p class="text-night-soft text-small">{{ $s['shipping']['parcel'][1] }}</p><p class="text-night-soft text-small">{{ $s['shipping']['parcel'][2] }}</p></div></div>
            </div>
        </x-slot:visual>
    </x-site.feature>

    <x-site.section>
        <div class="grid gap-10 lg:grid-cols-3">
            <div class="lg:col-span-2"><h2 class="text-teal-dark text-nav font-medium">{{ $s['review']['eyebrow'] }}</h2><blockquote class="text-h2 mt-5"><x-site.todo name="review" class="text-h3! px-4! py-3!" /></blockquote><p class="mt-5"><x-site.todo name="author" /></p></div>
            <div class="lg:border-line flex flex-col items-start gap-4 lg:border-l lg:pl-10"><h3 class="font-semibold">{{ $s['review']['stood_out'] }}</h3><x-site.todo name="stood_out" /><x-site.button variant="link" arrow href="#avis">{{ $s['review']['more'] }}</x-site.button></div>
        </div>
    </x-site.section>

    <x-site.section>
        <div class="flex flex-col items-start justify-between gap-6 lg:flex-row lg:items-end">
            <x-site.heading :eyebrow="$s['setup']['eyebrow']" :title="$s['setup']['title']" />
            <div class="flex shrink-0 flex-wrap gap-3"><x-site.button :href="route('register')">{{ $s['setup']['button'] }}</x-site.button><x-site.button variant="second" href="#contact">{{ $s['contact'] }}</x-site.button></div>
        </div>
        <div class="mt-12 grid gap-5 lg:grid-cols-2">
            <div class="bg-mint-2 rounded-card p-6 md:p-10">
                <h3 class="text-h3">{{ $s['setup']['left'] }}</h3>
                <ol class="mt-6 flex flex-col gap-3">@foreach ($s['setup']['steps'] as $i => $step)<li class="rounded-card flex items-center gap-4 bg-white px-4 py-3 font-medium"><span class="text-teal-dark text-small font-semibold">{{ $i + 1 }}</span>{{ $step }}</li>@endforeach</ol>
                <p class="text-small mt-5">{{ $s['setup']['saved'] }}</p>
            </div>
            <div class="border-line rounded-card flex flex-col border bg-white p-6 md:p-10">
                <h3 class="text-h3">{{ $s['setup']['right'] }}</h3>
                <ol class="mt-8 flex flex-col">@foreach ($s['setup']['track'] as $step)<li class="border-teal relative border-l pb-9 pl-7"><span aria-hidden="true" class="bg-teal absolute top-1 -left-2 size-4 rounded-full border-3 border-white"></span>{{ $step }}</li>@endforeach
                    <li class="relative pl-7"><span aria-hidden="true" class="border-teal absolute top-1 -left-2 size-4 rounded-full border-2 bg-white"></span><p class="font-semibold">{{ $s['setup']['end'] }}</p><ul class="mt-3 flex flex-wrap gap-2">@foreach ($s['setup']['choices'] as $choice)<li class="bg-mint-1 text-small rounded-full px-3 py-1.5 font-medium">{{ $choice }}</li>@endforeach</ul></li></ol>
            </div>
        </div>
    </x-site.section>

    <x-site.feature id="livraison" :words="$s['delivery']" panel="bg-mint-3" flip>
        <x-slot:visual>
            <div class="shadow-card rounded-card mx-auto max-w-md bg-white p-6">
                <p class="text-small text-soft mb-5">{{ $s['example'] }}</p>
                <ol>
                    @foreach ($s['delivery']['stops'] as $i => [$stop, $time])
                        <li @class(['relative pl-8', 'pb-6' => ! $loop->last])>
                            @unless ($loop->last)<span aria-hidden="true" @class(['absolute top-2 left-1.75 h-full border-l-2', 'border-teal' => $i < 3, 'border-edge border-dotted' => $i === 3])></span>@endunless
                            <span aria-hidden="true" @class(['absolute top-1 left-0 size-4 rounded-full', 'bg-teal' => $i < 4, 'border-edge border-2 bg-white' => $i === 4])></span>
                            <p class="flex justify-between gap-3"><span @class(['font-semibold' => $i < 4, 'text-soft' => $i === 4])>{{ $stop }}</span><span class="text-soft text-small">{{ $time }}</span></p>
                            @if ($i === 3)<div class="bg-muted rounded-bubble mt-3 rounded-tl-none px-3.5 py-2.5">{{ $s['chats']['cards'][2]['message'] }}</div><p class="text-teal-dark text-small mt-2 flex items-center gap-1.5 font-medium"><x-icon name="check" class="size-4" />{{ $s['delivery']['sent'] }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </x-slot:visual>
    </x-site.feature>

    <x-site.feature id="retours" :words="$s['returns']" panel="bg-aqua">
        <x-slot:visual>
            <figure class="mx-auto max-w-72"><div class="border-dark shadow-card max-h-120 overflow-hidden rounded-[2rem] border-8"><img src="/site/resultats.webp" width="750" height="1460" loading="lazy" alt="{{ $s['returns']['image'] }}" class="h-auto w-full"></div><figcaption class="text-small mt-3 text-center">{{ $s['example'] }}</figcaption></figure>
        </x-slot:visual>
    </x-site.feature>

    <x-site.section id="connexions" :pad="false">
        <div class="px-5 py-16 md:px-10 lg:py-24"><x-site.heading :eyebrow="$s['connections']['eyebrow']" :title="$s['connections']['title']" :lead="$s['connections']['lead']" /></div>
        <ul class="bg-line border-line grid grid-cols-2 gap-px border-t lg:grid-cols-4">
            @foreach ($s['connections']['cells'] as [$icon, $word])<li class="bg-page flex min-h-36 flex-col items-center justify-center gap-3 p-4 text-center font-medium"><x-icon :name="$icon" class="text-teal size-8" />{{ $word }}</li>@endforeach
            @foreach ($real as $code => $name)<li class="bg-page flex min-h-36 items-center justify-center p-4"><img src="{{ \App\Couriers\Couriers::logo($code) }}" alt="{{ $name }}" loading="lazy" class="max-h-20 max-w-36 object-contain"></li>@endforeach
            <li class="bg-dark flex min-h-36 flex-col justify-center gap-1 p-5 text-white"><p class="font-semibold">{{ $s['connections']['other'][0] }}</p><p class="text-night-soft text-small">{{ $s['connections']['other'][1] }}</p></li>
        </ul>
        <div class="border-line border-t px-5 py-10 md:px-10">
            <h3 class="font-semibold">{{ $s['couriers']['soon'] }}</h3>
            <p class="text-soft mt-1">{{ $s['couriers']['soon_text'] }}</p>
            <ul class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($soon as $code => $name)<li class="border-line rounded-control flex min-h-20 items-center justify-center border bg-white p-4"><img src="{{ \App\Couriers\Couriers::logo($code) }}" alt="{{ $name }}" loading="lazy" class="max-h-10 max-w-full object-contain"></li>@endforeach
            </ul>
        </div>
    </x-site.section>

    <x-site.section id="suivi">
        <x-site.heading :eyebrow="$s['explorer']['eyebrow']" :title="$s['explorer']['title']" :lead="$s['explorer']['lead']" />
        <div class="bg-mint-1 rounded-card mt-12 p-3 md:p-8" data-rise>
            <div class="shadow-card rounded-card grid overflow-hidden bg-white lg:grid-cols-[19rem_1fr]">
                <div class="border-line max-lg:border-b lg:border-r">
                    <p class="border-line flex justify-between gap-3 border-b px-5 py-4 font-semibold">{{ $s['explorer']['list'] }}<span class="text-small text-soft font-normal">{{ $s['example'] }}</span></p>
                    <div role="tablist" aria-label="{{ $s['explorer']['list'] }}" aria-orientation="vertical">
                        @foreach ($s['explorer']['orders'] as $i => $order)
                            <button type="button" role="tab" id="order-{{ $i }}" aria-controls="order-panel-{{ $i }}" aria-selected="{{ $i ? 'false' : 'true' }}" tabindex="{{ $i ? -1 : 0 }}" class="border-line aria-selected:bg-mint-2 flex w-full items-center justify-between gap-3 border-b px-5 py-3 text-left transition-colors focus-visible:-outline-offset-3"><span><span class="block font-medium">{{ $order['values'][0] }}</span><span class="text-soft text-small">{{ $order['number'] }}</span></span><span @class(['text-small rounded-full px-2.5 py-1 font-medium whitespace-nowrap', 'bg-wait-pale text-wait' => $order['tone'] === 'wait', 'bg-bad-pale text-bad' => $order['tone'] === 'bad'])>{{ $order['status'] }}</span></button>
                        @endforeach
                    </div>
                </div>
                @foreach ($s['explorer']['orders'] as $i => $order)
                    <div role="tabpanel" id="order-panel-{{ $i }}" aria-labelledby="order-{{ $i }}" @if ($i) hidden @endif class="appear grid md:min-h-96 md:grid-cols-[1fr_15rem]">
                        <div class="p-5 md:p-7">
                            <h3 class="mb-5 font-semibold">{{ $s['explorer']['journey'] }}</h3>
                            <ol>@foreach ($order['journey'] as [$stop, $time, $text])<li @class(['relative pl-7', 'pb-5' => ! $loop->last])>@unless ($loop->last)<span aria-hidden="true" class="border-teal absolute top-2 left-1.25 h-full border-l-2"></span>@endunless<span aria-hidden="true" class="bg-teal absolute top-1.5 left-0 size-3 rounded-full"></span><p class="flex flex-wrap justify-between gap-x-3"><span class="font-medium">{{ $stop }}</span><span class="text-soft text-small">{{ $time }}</span></p><p class="text-soft text-small">{{ $text }}</p></li>@endforeach</ol>
                        </div>
                        <div class="border-line bg-page p-5 max-md:border-t md:border-l md:p-6"><h3 class="mb-4 font-semibold">{{ $s['explorer']['customer'] }}</h3><dl class="flex flex-col gap-3">@foreach ($s['explorer']['fields'] as $j => $field)<div><dt class="text-soft text-small">{{ $field }}</dt><dd class="font-medium">{{ $order['values'][$j] }}</dd></div>@endforeach</dl></div>
                    </div>
                @endforeach
            </div>
        </div>
    </x-site.section>

    <x-site.section id="automatisations">
        <div class="grid gap-12 lg:grid-cols-[2fr_3fr]">
            <div class="flex flex-col items-start gap-7"><x-site.heading :eyebrow="$s['flows']['eyebrow']" :title="$s['flows']['title']" :lead="$s['flows']['lead']" /><x-site.button :href="route('register')">{{ $s['flows']['button'] }}</x-site.button></div>
            <ul class="border-line border-t">
                @foreach ($s['flows']['list'] as [$icon, $name, $when, $then])
                    <li class="border-line flex gap-4 border-b py-5"><span class="bg-mint-2 text-teal-dark rounded-control flex size-11 shrink-0 items-center justify-center"><x-icon :name="$icon" /></span><div><h3 class="font-semibold">{{ $name }}</h3><p class="text-soft mt-1 flex flex-col gap-x-5 sm:flex-row sm:flex-wrap"><span><span class="text-teal-dark font-medium">{{ $s['flows']['when'] }}</span> {{ Str::lcfirst($when) }}</span><span><span class="text-teal-dark font-medium">{{ $s['flows']['then'] }}</span> {{ Str::lcfirst($then) }}</span></p></div></li>
                @endforeach
            </ul>
        </div>
    </x-site.section>

    <x-site.section id="resultats">
        <x-site.heading :eyebrow="$s['results']['eyebrow']" :title="$s['results']['title']" :lead="$s['results']['lead']" />
        <div class="mt-12 grid gap-5 lg:grid-cols-2">
            @foreach ($s['results']['charts'] as [$title, $bars])
                <div class="border-line rounded-card border bg-white p-6 md:p-8" data-rise>
                    <h3 class="flex flex-wrap items-baseline justify-between gap-x-3 font-semibold">{{ $title }}<span class="text-soft text-small font-normal">{{ $s['example'] }}</span></h3>
                    <ul class="mt-6 flex flex-col gap-4">
                        @foreach ($bars as [$name, $rate])
                            <li><p class="flex justify-between gap-3"><span>{{ $name }}@if ($rate < 50) <span class="text-bad text-small font-medium">{{ $s['results']['low'] }}</span>@endif</span><span class="font-medium tabular-nums">{{ $rate }} %</span></p><div aria-hidden="true" class="bg-muted mt-1.5 h-2 rounded-full"><div @class(['h-full rounded-full', 'bg-teal' => $rate >= 50, 'bg-bad' => $rate < 50]) style="width: {{ $rate }}%"></div></div></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
        <div class="border-line mt-8 border-t">
            @foreach ($s['results']['more'] as [$title, $columns, $rows])
                <details class="group border-line border-b">
                    <summary class="flex min-h-14 items-center justify-between gap-4 py-4 font-semibold">{{ $title }}<x-icon name="down" class="text-teal size-5 transition-transform group-open:rotate-180" /></summary>
                    <div class="overflow-x-auto pb-5" tabindex="0" role="region" aria-label="{{ $title }}"><table class="w-full text-left whitespace-nowrap"><caption class="text-soft text-small pb-2 text-left">{{ $s['example'] }}</caption><thead class="text-soft text-small"><tr>@foreach ($columns as $word)<th scope="col" class="py-2 pr-6 font-medium">{{ $word }}</th>@endforeach</tr></thead><tbody>@foreach ($rows as $row)<tr class="border-line border-t">@foreach ($row as $cell)<td class="py-3 pr-6 tabular-nums">{{ $cell }}</td>@endforeach</tr>@endforeach</tbody></table></div>
                </details>
            @endforeach
        </div>
    </x-site.section>

    <x-site.section id="avis" :pad="false">
        <div class="px-5 py-16 md:px-10"><x-site.heading :eyebrow="$s['reviews']['eyebrow']" :title="$s['reviews']['title']" /></div>
        <ul class="bg-line border-line grid gap-px border-t md:grid-cols-2 lg:grid-cols-3">
            @for ($i = 0; $i < 6; $i++)<li @class(['flex min-h-48 flex-col items-start justify-between gap-6 p-6 md:p-8', 'bg-dark' => $i === 0, 'bg-page' => $i > 0])><x-site.todo name="review" /><x-site.todo name="author" /></li>@endfor
        </ul>
    </x-site.section>

    <x-site.section id="questions">
        <div class="grid gap-12 lg:grid-cols-[2fr_3fr]">
            <div class="flex flex-col items-start gap-7"><x-site.heading :eyebrow="$s['faq']['eyebrow']" :title="$s['faq']['title']" /><x-site.button variant="second" href="#contact">{{ $s['faq']['button'] }}</x-site.button></div>
            <x-site.faq :items="$s['faq']['list']" />
        </div>
    </x-site.section>

    <x-site.section :pad="false">
        <div class="bg-mint-1 px-5 py-16 md:px-10 lg:py-24">
            <x-site.heading :eyebrow="$s['final']['eyebrow']" :title="$s['final']['title']" />
            <ol class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">@foreach ($s['final']['times'] as [$when, $what])<li class="border-teal border-t-2 pt-4"><h3 class="font-semibold">{{ $when }}</h3><p class="mt-1">{{ $what }}</p></li>@endforeach</ol>
            <div class="mt-12 flex flex-col gap-3 sm:flex-row"><x-site.button size="hero" arrow :href="route('register')">{{ $s['hero']['button'] }}</x-site.button><x-site.button variant="second" size="hero" href="#contact">{{ $s['contact'] }}</x-site.button></div>
            <p class="text-small mt-5">{{ $s['final']['note'] }}</p>
        </div>
    </x-site.section>
</x-site.layout>
