<div class="gap-section flex flex-col">
    <div class="flex flex-wrap items-start justify-between gap-x-6">
        <x-heading :title="__('admin.clients.title')" :intro="__('admin.clients.intro')" />
        <form method="POST" action="{{ route('admin.logout') }}">@csrf
            <x-button variant="quiet" type="submit">{{ __('auth.logout') }}</x-button>
        </form>
    </div>

    <x-card>
        <x-input name="q" type="search" wire:model.live.debounce.300ms="q" :label="__('admin.clients.search')" autocomplete="off" />
    </x-card>

    <p role="status" class="font-medium">{{ trans_choice('admin.clients.count', $clients->total()) }}</p>

    <ul class="grid gap-4 lg:grid-cols-2">
        @foreach ($clients as $client)
            <li wire:key="client-{{ $client->id }}" class="bg-card border-line rounded-card p-card border">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                    <h2 class="text-lead min-w-0 font-semibold wrap-anywhere">{{ $client->shop_name ?: __('admin.clients.no_shop') }}</h2>
                    @if ($client->blocked_at)
                        <x-badge tone="bad" icon="cross">{{ __('admin.clients.blocked') }}</x-badge>
                    @elseif ($client->setup_completed_at)
                        <x-badge tone="ok" icon="check">{{ __('admin.clients.ready') }}</x-badge>
                    @else
                        <x-badge tone="wait" icon="clock">{{ __('admin.clients.step', ['step' => $client->setup_step, 'last' => App\Models\Seller::LAST_STEP]) }}</x-badge>
                    @endif
                </div>
                <p class="mt-1 wrap-anywhere">{{ $client->name }}@if ($client->shop_city), {{ $client->shop_city }}@endif</p>
                <p class="text-soft text-small wrap-anywhere">{{ $client->email }}</p>
                <p class="text-soft text-small">{{ __('admin.clients.since', ['date' => App\Support\Text::date($client->created_at, false)]) }}</p>
                <div class="border-line mt-4 flex flex-wrap items-center justify-between gap-x-4 border-t pt-2">
                    <p><span class="font-semibold">{{ trans_choice('admin.clients.orders', $client->orders_count) }}</span>
                        @if ($client->problems_count)<span class="text-bad text-small flex items-center gap-1.5 font-medium"><x-icon name="alert" class="size-4" />{{ trans_choice('admin.clients.problems', $client->problems_count) }}</span>@endif</p>
                    @if ($client->blocked_at)
                        <x-button variant="quiet" wire:click="unblock({{ $client->id }})">{{ __('admin.clients.unblock') }}<span class="sr-only"> {{ $client->email }}</span></x-button>
                    @else
                        <x-button variant="quiet" data-open="block-{{ $client->id }}">{{ __('admin.clients.block') }}<span class="sr-only"> {{ $client->email }}</span></x-button>
                    @endif
                </div>
                @unless ($client->blocked_at)
                    <x-confirm id="block-{{ $client->id }}" :title="__('admin.clients.block_title', ['name' => $client->shop_name ?: $client->name])" :text="__('admin.clients.block_text')">
                        <x-button variant="danger" class="sm:min-w-0!" data-close wire:click="block({{ $client->id }})">{{ __('admin.clients.block_yes') }}</x-button>
                    </x-confirm>
                @endunless
            </li>
        @endforeach
    </ul>
    <x-pages :list="$clients" />
</div>
