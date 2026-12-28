@php($unknown = __('admin.unknown'))
<div class="gap-section flex flex-col">
    <x-admin-nav />
    <div>
        <x-button variant="quiet" :href="route('admin.clients')">{{ __('admin.client.back') }}</x-button>
        <x-heading :title="$client->shop_name ?: __('admin.clients.no_shop')" />
        <p class="mt-3"><x-client-status :status="$status" /></p>
    </div>

    <x-card :title="__('admin.client.account')">
        <dl class="grid gap-4 sm:grid-cols-2">
            @foreach (['owner' => $client->name, 'city' => $client->shop_city, 'email' => $client->email, 'since' => App\Support\Text::date($client->created_at, false)] as $key => $value)
                <div class="min-w-0"><dt class="text-soft text-small">{{ __("admin.client.$key") }}</dt><dd class="font-medium wrap-anywhere">{{ $value ?: $unknown }}</dd></div>
            @endforeach
        </dl>
        <div class="border-line mt-4 border-t pt-2">
            @if ($client->blocked_at)
                <x-button variant="quiet" wire:click="unblock({{ $client->id }})">{{ __('admin.clients.unblock') }}</x-button>
            @else
                <x-button variant="quiet" data-open="block">{{ __('admin.clients.block') }}</x-button>
                <x-confirm id="block" :title="__('admin.clients.block_title', ['name' => $client->shop_name ?: $client->name])" :text="__('admin.clients.block_text')">
                    <x-button variant="danger" class="sm:min-w-0!" data-close wire:click="block({{ $client->id }})">{{ __('admin.clients.block_yes') }}</x-button>
                </x-confirm>
            @endif
        </div>
    </x-card>

    <section aria-labelledby="client-errors" class="flex flex-col gap-4">
        <h2 id="client-errors" class="text-lead font-semibold">{{ __('admin.errors.title') }}</h2>
        <div id="news" tabindex="-1" class="outline-none">@if ($news !== '')<x-message :title="$news" :tone="$bad ? 'bad' : 'ok'" />@endif</div>
        @if ($total === 0)
            <p class="bg-card border-line rounded-card p-card flex items-center gap-3 border font-medium"><x-icon name="check" class="text-ok" />{{ __('admin.errors.none') }}</p>
        @else
            @include('livewire.admin.error-list', ['showShop' => false])
            @if ($total > count($incidents))<x-button variant="quiet" class="self-start" :href="route('admin.errors', ['boutique' => $client->id])">{{ __('admin.client.all_errors', ['count' => $total]) }}</x-button>@endif
        @endif
    </section>

    <x-card :title="__('admin.client.connections')">
        <ul>
            @foreach ($connections as $one)
                <li class="border-line border-t py-4 first:border-t-0 first:pt-0 last:pb-0" data-connection="{{ $one['kind'] }}">
                    <p class="flex flex-wrap items-center gap-2 font-medium wrap-anywhere">{{ __("admin.client.kinds.{$one['kind']}") }}@if ($one['name']) : {{ $one['name'] }}@endif
                        <x-badge :tone="['connected' => 'ok', 'problem' => 'bad'][$one['state']] ?? 'info'" :icon="['connected' => 'check', 'problem' => 'alert'][$one['state']] ?? 'off'">{{ __('admin.client.states.'.$one['state']) }}</x-badge>
                        @if ($one['simulated'])<x-test-mark />@endif</p>
                    @if ($one['kind'] === 'whatsapp' && $one['simulated'])<p class="text-soft text-small mt-1">{{ __('admin.client.whatsapp_note') }}</p>@endif
                    <p class="text-small mt-2">{{ __('admin.client.last_activity') }} : {{ $one['last'] ? App\Support\Text::date($one['last']) : __('admin.client.never') }}</p>
                    <p class="text-small wrap-anywhere">{{ __('admin.client.last_error') }} : @if ($one['error']){{ App\Support\Text::date($one['error']->last_at) }}. {{ $one['error']->words()[0] }}@else{{ __('admin.client.no_error') }}@endif</p>
                </li>
            @endforeach
        </ul>
    </x-card>

    <section aria-labelledby="activity" class="flex flex-col gap-4">
        <div><h2 id="activity" class="text-lead font-semibold">{{ __('admin.client.activity') }}</h2><p class="text-soft text-small mt-1">{{ __('admin.client.activity_note') }}</p></div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-figure :label="__('admin.client.today')" :value="$activity->today" />
            <x-figure :label="__('admin.client.week')" :value="$activity->week" />
            <x-figure :label="__('admin.client.rate')" :value="$activity->rate === null ? null : __('figures.percent', ['value' => $activity->rate])">{{ __('figures.rates.confirmation.2', ['part' => $activity->confirmed, 'total' => $activity->week]) }}</x-figure>
            <x-figure :label="__('admin.client.failed')" :value="$activity->failed">{{ $activity->uncertain > 0 ? trans_choice('admin.client.uncertain', $activity->uncertain) : '' }}</x-figure>
        </div>
        <p>{{ __('admin.client.last_order') }} : <span class="font-medium">{{ $activity->last ? App\Support\Text::date($activity->last) : __('admin.client.no_order_yet') }}</span></p>
    </section>

    <div class="gap-section grid items-start lg:grid-cols-2">
        <x-card :title="__('admin.client.orders')" class="min-w-0">
            <ul data-orders>
                @forelse ($orders as $order)
                    <li class="border-line flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t py-4 first:border-t-0 first:pt-0 last:pb-0">
                        <div class="min-w-0"><p class="font-medium wrap-anywhere">{{ $order->customer_name ?: $unknown }} @if ($order->is_test)<x-test-mark />@endif</p>
                            <p class="text-soft text-small wrap-anywhere">{{ $order->city ?: $unknown }}, {{ App\Support\Text::date($order->created_at) }}</p></div>
                        <div class="flex flex-wrap items-center gap-3"><span class="font-medium whitespace-nowrap">{{ $order->price() }}</span><x-status :status="$order->status" /></div>
                    </li>
                @empty
                    <li class="text-soft">{{ __('admin.client.no_orders') }}</li>
                @endforelse
            </ul>
        </x-card>
        <x-card :title="__('admin.client.messages')" class="min-w-0">
            <ul data-messages>
                @forelse ($messages as $message)
                    <li class="border-line border-t py-4 first:border-t-0 first:pt-0 last:pb-0">
                        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                            <p class="font-medium">{{ __("admin.client.message_types.{$message['type']}") }} @if ($message['simulated'])<x-test-mark />@endif</p>
                            <x-badge :tone="['sent' => 'ok', 'sending' => 'wait', 'retry' => 'wait'][$message['status']] ?? 'bad'" :icon="['sent' => 'check', 'sending' => 'clock', 'retry' => 'clock'][$message['status']] ?? 'alert'">{{ __("admin.client.message_states.{$message['status']}") }}</x-badge>
                        </div>
                        <p class="text-soft text-small wrap-anywhere">{{ App\Support\Text::date($message['at']) }}, {{ __('admin.errors.order', ['number' => $message['number']]) }}</p>
                        @if ($message['reason'] !== null)<p class="text-small mt-1">{{ __('admin.client.reason') }} : {{ $message['reason'] ?: $unknown }}</p>@endif
                    </li>
                @empty
                    <li class="text-soft">{{ __('admin.client.no_messages') }}</li>
                @endforelse
            </ul>
        </x-card>
    </div>
</div>
