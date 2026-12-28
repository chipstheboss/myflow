{{-- One card for each thing to connect. One main button: the first key that is still missing. --}}
@php($words = __('connections.quick'))
@php($noSite = $sites->isEmpty())
@php($addCourier = $couriers->isEmpty() && $changing === null)
<div class="gap-section flex flex-col" @if ($waiting) wire:poll.3s="look" @endif>
    <div role="status" class="empty:hidden">@if ($news !== '')<x-message :title="$news" />@endif</div>

    <x-card data-connect="site">
        <h2 class="text-lead flex items-center gap-3 font-semibold"><span aria-hidden="true" class="bg-brand-pale text-brand rounded-control flex size-11 shrink-0 items-center justify-center"><x-icon name="home" /></span>{{ $words['site']['title'] }}</h2>
        <p class="text-soft mt-3">{{ $words['site']['text'] }}</p>
        @foreach ($stores as $store)
            @php($isSite = $store->company === 'custom_site')
            <div wire:key="store-{{ $store->id }}" class="border-line mt-5 border-t pt-4" data-connection>
                <p class="mb-2 font-medium">{{ $store->name() }}</p>
                <x-connection :connection="$store" />
                @if ($changing === $store->id)
                    <x-key-form class="mt-4" save="saveSite" name="siteKey" :label="$words['site']['label']" :help="$words['site']['help']" cancel />
                @else
                    @if ($isSite)
                        <p class="text-small mt-3"><span class="text-soft">{{ $words['key'] }}</span> <span class="font-mono">{{ $store->masked() }}</span></p>
                        @if ($store->verified_at === null)
                            <div class="bg-brand-pale rounded-control mt-4 p-4">
                                <p class="font-semibold">{{ $words['site']['last'] }}</p>
                                <p class="text-small mt-1 mb-4">{{ $words['site']['last_text'] }}</p>
                                <x-copy :name="'address-'.$store->id" :label="$words['site']['address']" :value="route('store.orders', $store->public_id)" />
                            </div>
                        @endif
                    @endif
                    <div class="mt-1 flex flex-wrap gap-x-6">
                        @if ($isSite)<x-button variant="quiet" wire:click="change({{ $store->id }})">{{ $words['change'] }}<span class="sr-only"> {{ $store->name() }}</span></x-button>@endif
                        <x-button variant="quiet" :href="$store->link()">{{ __('pages.settings.manage', ['name' => $store->name()]) }}</x-button>
                    </div>
                @endif
            </div>
        @endforeach
        @if ($noSite)
            <x-key-form class="mt-5" save="saveSite" name="siteKey" :label="$words['site']['label']" :help="$words['site']['help']" main />
            <p class="text-soft text-small mt-4">{{ $words['site']['platform'] }}</p>
        @endif
        <x-button variant="quiet" class="mt-1" :href="route('settings.stores')">{{ $noSite ? $words['site']['other'] : __('pages.settings.add_store') }}</x-button>
    </x-card>

    <x-card data-connect="courier">
        <h2 class="text-lead flex items-center gap-3 font-semibold"><span aria-hidden="true" class="bg-brand-pale text-brand rounded-control flex size-11 shrink-0 items-center justify-center"><x-icon name="truck" /></span>{{ $words['courier']['title'] }}</h2>
        <p class="text-soft mt-3">{{ $words['courier']['text'] }}</p>
        @foreach ($couriers as $one)
            <div wire:key="courier-{{ $one->id }}" class="border-line mt-5 border-t pt-4" data-connection>
                <p class="mb-2 flex flex-wrap items-center gap-2 font-medium"><x-courier-logo :company="$one->company" /> {{ $one->name() }} @if ($one->company === $usual)<x-badge>{{ __('pages.settings.usual') }}</x-badge>@endif</p>
                @if ($one->check_started_at)
                    <x-loading :text="__('setup.courier.checking')" />
                @else
                    <x-connection :connection="$one" words="connections.state_courier" />
                @endif
                @if ($changing === $one->id)
                    <p class="text-soft text-small mt-4">{{ __('couriers.connect.keep') }}</p>
                    <x-key-form class="mt-4" save="saveCourier" :courier="$courier" cancel />
                @else
                    <p class="text-small mt-3"><span class="text-soft">{{ $words['key'] }}</span> <span class="font-mono">{{ $one->masked() }}</span></p>
                    <div class="mt-1 flex flex-wrap gap-x-6">
                        <x-button variant="quiet" wire:click="change({{ $one->id }})">{{ $words['change'] }}<span class="sr-only"> {{ $one->name() }}</span></x-button>
                        <x-button variant="quiet" :href="$one->link()">{{ __('pages.settings.manage', ['name' => $one->name()]) }}</x-button>
                    </div>
                @endif
            </div>
        @endforeach
        @if ($addCourier)
            <div class="mt-5 flex flex-col gap-5">
                <ul class="flex flex-wrap gap-2" aria-label="{{ __('couriers.connect.list') }}">
                    @foreach (app(\App\Couriers\Couriers::class)->real() as $code => $name)<li><x-courier-logo :company="$code" /><span class="sr-only">{{ $name }}</span></li>@endforeach
                </ul>
                <x-select name="company" wire:model.live="company" :label="$words['courier']['choose']" :options="$companies" />
                {{-- The key can be pasted before or after choosing the company --}}
                <x-key-form wire:key="new-{{ $company }}" save="saveCourier" :courier="$courier" name="access.key" :label="$words['courier']['label']" :help="$words['courier']['help']" :main="! $noSite" />
            </div>
        @endif
        <div class="mt-1 flex flex-wrap gap-x-6"><x-button variant="quiet" :href="route('settings.connect')">{{ $couriers->isEmpty() ? __('couriers.connect.other') : __('pages.settings.add_courier') }}</x-button></div>
    </x-card>
</div>
