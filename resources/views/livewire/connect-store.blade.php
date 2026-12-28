<div class="gap-section flex flex-col">
    @if ($connection === null)
        <x-heading :title="__('stores.choose.title')" :intro="__('stores.choose.intro')" />
        @if ($requested !== '')<x-message :title="__('stores.request.done', ['name' => $requested])">{{ __('stores.request.next') }}</x-message>@endif
        <ul class="flex flex-col gap-3" aria-label="{{ __('stores.choose.list') }}">
            @foreach ($types as $code => $one)
                <li wire:key="type-{{ $code }}">
                    <button type="button" wire:click="choose('{{ $code }}')" class="bg-card border-line rounded-card p-card hover:border-brand flex w-full cursor-pointer items-center gap-4 border text-left data-loading:pointer-events-none data-loading:opacity-60">
                        <x-icon :name="$one->isSimulated() ? 'automation' : ['Sends' => 'home', 'File' => 'inbox', 'ByHand' => 'phone'][$one->mode()->name]" class="text-brand" />
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1 font-semibold">{{ $one->name() }} @if ($one->isSimulated())<x-test-mark />@endif</span>
                            <span class="text-soft text-small mt-1 block">{{ $one->about() }}</span>
                        </span>
                    </button>
                </li>
            @endforeach
        </ul>
        @if ($missing)
            <x-card :title="__('stores.request.title')">
                <form wire:submit="request" class="flex flex-col gap-4" novalidate>
                    <x-input name="wanted" wire:model="wanted" :label="__('stores.request.name')" :help="__('stores.request.help')" autocomplete="off" />
                    <div><x-button type="submit">{{ __('stores.request.send') }}</x-button></div>
                </form>
            </x-card>
        @endif
        <div class="flex flex-col gap-3">
            @unless ($missing || $requested !== '')<x-button variant="quiet" class="self-start" wire:click="askForAnother">{{ __('stores.request.open') }}</x-button>@endunless
            @if ($setup)
                <div><x-button variant="second" wire:click="leave">{{ __('setup.skip') }}</x-button></div>
            @else
                <x-button variant="quiet" class="self-start" :href="route('settings.connections')">{{ __('couriers.connect.settings') }}</x-button>
            @endif
        </div>
    @else
        <x-heading :title="$connection->name()">
            <p class="text-soft mt-2 flex flex-wrap items-center gap-2">@if ($type->isSimulated())<x-test-mark />@endif{{ $type->about() }}</p>
        </x-heading>
        <div role="status" class="empty:hidden">@if ($news !== '')<x-message wire:key="news-{{ md5($news) }}" :title="$news" />@endif</div>

        <x-card>
            <ol class="flex flex-col gap-5">
                @foreach ($type->steps() as $i => $step)
                    <li class="flex gap-3" wire:key="step-{{ $step }}">
                        <span aria-hidden="true" class="bg-brand-pale text-brand flex size-7 shrink-0 items-center justify-center rounded-full font-semibold">{{ $i + 1 }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="mt-0.5">{{ $type->step($step) }}</p>
                            @if ($step === 'address')
                                <div class="mt-3"><x-copy name="address" :label="__('setup.store.address')" :value="route('store.orders', $connection->public_id)" /></div>
                            @elseif ($step === 'key')
                                <div class="mt-3">
                                    @if ($newKey !== '')
                                        <div wire:key="new-{{ $newKey }}">
                                            <x-copy name="key" :label="__('setup.store.key')" :value="$newKey" />
                                            <p class="text-small mt-2 font-medium">{{ __('setup.store.key_once') }}</p>
                                        </div>
                                    @else
                                        <p class="mb-2 font-medium">{{ __('setup.store.key') }}</p>
                                        <p class="font-mono">{{ $connection->masked() }}</p>
                                        <p class="text-soft text-small mt-2">{{ __('setup.store.key_hidden') }}</p>
                                    @endif
                                    @if ($newKey === '' || $connection->problem === 'bad_key')
                                        <x-button variant="quiet" data-open="renew-key">{{ __('setup.store.renew') }}</x-button>
                                    @endif
                                </div>
                            @elseif ($step === 'example')
                                <x-button variant="quiet" :href="route('stores.example')" download>{{ __('stores.file.example') }}</x-button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
            @if ($newKey !== '')<p class="text-soft text-small mt-5">{{ __('setup.store.help') }}</p>@endif
        </x-card>

        @if ($mode === 'Sends')
            <x-card>
                @if ($connection->check_started_at)
                    <div wire:poll.2s="waitForOrder">
                        <x-loading :text="__('setup.store.waiting')" />
                        @unless ($canTest)<p class="text-soft mt-3">{{ __('setup.store.waiting_help') }}</p>@endunless
                    </div>
                @else
                    <x-connection :$connection />
                    @if ($canTest || ! $connection->verified_at || $connection->problem)
                        <x-button wire:click="check" class="mt-5">{{ __($canTest ? 'stores.test_order' : 'setup.store.check') }}</x-button>
                    @endif
                @endif
            </x-card>
            @unless ($type->isSimulated())
                <x-confirm id="renew-key" :title="__('setup.store.renew_title')" :text="__('setup.store.renew_text')">
                    <x-button variant="danger" wire:click="renewKey" data-close>{{ __('setup.store.renew') }}</x-button>
                </x-confirm>
            @endunless
        @elseif (! $setup)
            <div><x-button :href="$mode === 'File' ? route('stores.file', $connection->id) : route('orders.new')">{{ __($mode === 'File' ? 'stores.file.open' : 'stores.new.open') }}</x-button></div>
        @endif

        @unless ($setup)
            @if ($canImport && $connected)
                <x-card :title="__('stores.import.title')">
                    <p class="mb-4">{{ __('stores.import.text') }}</p>
                    <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                        <x-button variant="second" wire:click="import(false)">{{ __('stores.import.only') }}</x-button>
                        <x-button variant="second" wire:click="import(true)">{{ __('stores.import.start') }}</x-button>
                    </div>
                </x-card>
            @endif
            @if (in_array('status_address', $type->fields(), true) && $connection->verified_at)
                <x-card :title="__('stores.status_address.title')">
                    <p class="mb-4">{{ __('stores.status_address.text') }}</p>
                    @if (isset($connection->credentials['status_address']))<p class="mb-4">{{ __('stores.status_address.now') }} <span class="font-mono">{{ $connection->masked('status_address') }}</span></p>@endif
                    <form wire:submit="saveAddress" class="flex flex-col gap-4" novalidate>
                        <x-input name="address" id="status-address" type="url" wire:model="address" :label="__('stores.status_address.label')" :help="__('stores.status_address.help')" autocomplete="off" />
                        <div><x-button variant="second" type="submit">{{ __('stores.save') }}</x-button></div>
                    </form>
                </x-card>
            @endif
            <x-card>
                <form wire:submit="saveName" class="flex flex-col gap-4" novalidate>
                    <x-input name="name" wire:model="name" :label="__('stores.name')" :help="__('stores.name_help')" maxlength="50" autocomplete="off" />
                    <div><x-button variant="second" type="submit">{{ __('stores.save') }}</x-button></div>
                </form>
            </x-card>
        @endunless

        <div class="flex flex-col gap-3">
            @if ($setup)
                <div><x-button wire:click="leave" :variant="$connected ? 'main' : 'second'">{{ $connected ? __('setup.continue') : __('setup.skip') }}</x-button></div>
                <x-button variant="quiet" class="self-start" wire:click="backToList">{{ __('stores.choose.other') }}</x-button>
            @else
                <x-button variant="quiet" class="self-start" :href="route('settings.connections')">{{ __('couriers.connect.settings') }}</x-button>
                <x-button variant="quiet" class="self-start" data-open="disconnect">{{ __('couriers.disconnect.open') }}</x-button>
                <x-confirm id="disconnect" :title="__('couriers.disconnect.title', ['name' => $connection->name()])" :text="__('stores.disconnect.text')">
                    <x-button variant="danger" wire:click="disconnect" data-close>{{ __('couriers.disconnect.yes') }}</x-button>
                </x-confirm>
            @endif
        </div>
    @endif
</div>
