<div class="gap-section flex flex-col">
    @if ($courier === null)
        <x-heading :title="__($setup ? 'setup.courier.heading' : 'couriers.connect.title')" :intro="__('setup.courier.intro')" />
        @if ($requested !== '')
            <x-message :title="__('couriers.request.done', ['name' => $requested])">{{ __($setup ? 'couriers.request.next' : 'couriers.request.later') }}</x-message>
        @endif
        <div class="flex flex-col gap-4">
            <x-input name="search" type="search" wire:model.live.debounce.250ms="search" :label="__('couriers.connect.search')" autocomplete="off" />
            <ul class="flex flex-col gap-3" aria-label="{{ __('couriers.connect.list') }}">
                @foreach ($couriers as $code => $one)
                    <li wire:key="company-{{ $code }}">
                        <button type="button" wire:click="choose('{{ $code }}')" class="bg-card border-line rounded-card p-card hover:border-brand flex w-full cursor-pointer items-center gap-4 border text-left data-loading:pointer-events-none data-loading:opacity-60">
                            <x-courier-logo :company="$code" />
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 font-semibold">{{ $one->name() }} @if ($one->isSimulated())<x-test-mark />@endif</span>
                                <span class="text-soft text-small mt-1 block">{{ __($one->isSimulated() ? 'couriers.simulated' : 'couriers.real') }}</span>
                                @isset($connections[$code])<span class="text-small mt-1 block font-medium">{{ __('connections.state_courier.'.$connections[$code]->state()->value) }}</span>@endisset
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>
            @if ($soon !== [])
                <h2 class="text-lead mt-4 font-semibold">{{ __('couriers.soon.title') }}</h2>
                <p class="text-soft">{{ __('couriers.soon.text') }}</p>
                <ul class="flex flex-col gap-3" aria-label="{{ __('couriers.soon.title') }}">
                    @foreach ($soon as $code => $name)
                        <li wire:key="soon-{{ $code }}" class="border-line rounded-card p-card flex flex-wrap items-center gap-4 border">
                            <x-courier-logo :company="$code" />
                            <span class="min-w-0 flex-1 font-semibold">{{ $name }}</span>
                            <x-button variant="quiet" wire:click="askFor('{{ $code }}')">{{ __('couriers.soon.ask') }}<span class="sr-only"> {{ $name }}</span></x-button>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($couriers === [] && $soon === [])<p role="status">{{ __('couriers.connect.none', ['search' => $search]) }}</p>@endif
        </div>
        @if ($missing)
            <x-card :title="__('couriers.request.title')">
                <form wire:submit="request" class="flex flex-col gap-4" novalidate>
                    <x-input name="wanted" wire:model="wanted" :label="__('couriers.request.name')" :help="__('couriers.request.help')" autocomplete="off" />
                    <div><x-button type="submit">{{ __('couriers.request.send') }}</x-button></div>
                </form>
            </x-card>
        @endif
        <div class="flex flex-col gap-3">
            @unless ($missing || $requested !== '')<x-button variant="quiet" class="self-start" wire:click="askForAnother">{{ __('couriers.request.open') }}</x-button>@endunless
            @if ($setup)
                <div><x-button variant="second" wire:click="leave">{{ __('setup.skip') }}</x-button></div>
            @else
                <x-button variant="quiet" class="self-start" :href="route('settings.connections')">{{ __('couriers.connect.settings') }}</x-button>
            @endif
        </div>
    @else
        <x-courier-logo :company="$company" class="h-16! w-32!" />
        <x-heading :title="$courier->name()">
            <p class="text-soft mt-2 flex flex-wrap items-center gap-2">@if ($courier->isSimulated())<x-test-mark />@endif{{ __($courier->isSimulated() ? 'couriers.simulated' : 'couriers.real') }}</p>
        </x-heading>

        @if ($connection)
            <x-card class="flex flex-col gap-4">
                @if ($connection->check_started_at)
                    <div wire:poll.1s="waitForCheck"><x-loading :text="__('setup.courier.checking')" /></div>
                @else
                    <x-connection :$connection words="connections.state_courier" />
                    <dl class="text-small flex flex-col gap-2">
                        @foreach ($courier->fields() as $field)
                            <div class="flex flex-wrap gap-x-2"><dt class="text-soft">{{ __("couriers.fields.$field.label", ['company' => $courier->name()]) }}</dt><dd class="font-mono">{{ $connection->masked($field) }}</dd></div>
                        @endforeach
                    </dl>
                    @if ($connected && ! $setup)
                        @if ($usual)
                            <p class="font-medium">{{ __('couriers.connect.is_usual') }}</p>
                        @else
                            <div><x-button variant="second" wire:click="makeUsual">{{ __('couriers.connect.make_usual') }}</x-button></div>
                        @endif
                    @endif
                    @if ($connected && ! $replacing)
                        <x-button variant="quiet" class="self-start" wire:click="$set('replacing', true)">{{ __('couriers.connect.replace') }}</x-button>
                    @endif
                @endif
            </x-card>
        @endif

        @if ($connected && $newsAddress)
            <x-card>
                <p class="mb-4">{{ __('couriers.news_address', ['company' => $courier->name()]) }}</p>
                <x-copy name="news-address" :label="__('setup.store.address')" :value="$newsAddress" />
            </x-card>
        @endif

        @if (! $connection?->check_started_at && (! $connected || $replacing))
            <form wire:submit="check" wire:key="access-{{ $company }}" class="flex flex-col gap-5" novalidate>
                @if ($connection)<p class="text-soft">{{ __('couriers.connect.keep') }}</p>@endif
                @foreach ($courier->fields() as $field)
                    <x-input name="access.{{ $field }}" wire:model="access.{{ $field }}" :type="$field === 'key' ? 'password' : 'text'" autocomplete="off"
                        :label="__('couriers.fields.'.$field.'.label', ['company' => $courier->name()])" :help="$courier->help($field)" />
                @endforeach
                <x-button type="submit">
                    <span wire:loading.remove wire:target="check">{{ __('setup.courier.check') }}</span>
                    <span wire:loading wire:target="check">{{ __('setup.courier.checking') }}</span>
                </x-button>
            </form>
        @endif

        <div class="flex flex-col gap-3">
            @if ($setup)
                <div><x-button wire:click="leave" :variant="$connected && ! $replacing ? 'main' : 'second'">{{ $connected ? __('setup.continue') : __('setup.skip') }}</x-button></div>
            @endif
            <x-button variant="quiet" class="self-start" wire:click="backToList">{{ __('couriers.connect.other') }}</x-button>
            @unless ($setup)
                <x-button variant="quiet" class="self-start" :href="route('settings.connections')">{{ __('couriers.connect.settings') }}</x-button>
                @if ($connection)
                    <x-button variant="quiet" class="self-start" data-open="disconnect">{{ __('couriers.disconnect.open') }}</x-button>
                    <x-confirm id="disconnect" :title="__('couriers.disconnect.title', ['name' => $courier->name()])" :text="__('couriers.disconnect.'.($usual ? 'text_usual' : 'text'), ['name' => $courier->name()])">
                        <x-button variant="danger" wire:click="disconnect" data-close>{{ __('couriers.disconnect.yes') }}</x-button>
                    </x-confirm>
                @endif
            @endunless
        </div>
    @endif
</div>
