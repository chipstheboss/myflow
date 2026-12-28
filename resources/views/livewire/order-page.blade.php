@php($wait = $working ? '2s' : '20s')
<div class="gap-section flex flex-col" wire:poll.{{ $wait }}>
    <div>
        <x-button variant="quiet" :href="route('orders')">{{ __('order.back') }}</x-button>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-title min-w-0 font-bold tracking-tight wrap-anywhere">{{ __('order.title', ['number' => $order->number]) }} @if ($order->is_test)<x-test-mark />@endif</h1>
            <div role="status"><x-status :status="$order->status" /></div>
        </div>
    </div>

    @if (session('success'))<x-message :title="session('success')" />@endif
    <div id="news" tabindex="-1" class="outline-none empty:hidden">@if ($news !== '')<x-message wire:key="news-{{ md5($news) }}" :title="$news" :tone="$bad ? 'bad' : 'ok'" />@endif</div>

    {{-- What to do now --}}
    @if ($order->alerts->isNotEmpty() || $retry)
        <x-card :title="__('todo.title')">
            <ul>
                @foreach ($order->alerts as $alert)
                    <li wire:key="alert-{{ $alert->id }}" class="border-line border-t py-3 first:border-t-0 first:pt-0">
                        <p>{{ $alert->text }}</p>
                        @php($problem = Str::after($alert->key, 'problem:'))
                        @if (in_array($problem, ['phone_unclear', 'city_unclear'], true) && $canCorrect)
                            <x-button variant="quiet" wire:click="openCorrection">{{ __("alerts.links.$problem") }}</x-button>
                        @elseif ($problem === 'city_unknown')
                            <x-button variant="quiet" :href="route('settings.cities')">{{ __('alerts.links.city_unknown') }}</x-button>
                        @elseif (in_array($problem, ['courier_missing', 'courier_rejected'], true))
                            <x-button variant="quiet" :href="route('settings.connect')">{{ __("alerts.links.$problem") }}</x-button>
                        @elseif (! ($retry && in_array($problem, ['parcel_uncertain', 'parcel_failed', 'parcel_refused', 'message_failed', 'step_failed', 'not_confirmed', 'address_incomplete'], true)))
                            <x-button variant="quiet" wire:click="done({{ $alert->id }})">{{ __('alerts.done') }}</x-button>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($retry && $mustCheck)
                <div class="border-line mt-2 flex flex-col gap-4 border-t pt-4">
                    <p class="font-semibold">{{ __('order.check.title', ['company' => $company]) }}</p>
                    <p>{{ __('order.check.text', ['reference' => $order->parcel->reference]) }}</p>
                    <form wire:submit="found" class="flex flex-col gap-3">
                        <x-input name="tracking" wire:model="tracking" :label="__('order.check.tracking')" autocomplete="off" />
                        <div><x-button type="submit">{{ __('order.check.exists') }}</x-button></div>
                    </form>
                    <div><x-button variant="second" data-open="create-again">{{ __('order.check.missing') }}</x-button></div>
                </div>
                <x-confirm id="create-again" :title="__('order.check.confirm_title')" :text="__('order.check.confirm_text', ['company' => $company])">
                    <x-button class="sm:min-w-0!" data-close wire:click="retry({{ $retry->id }}, true)">{{ __('order.check.confirm_yes') }}</x-button>
                </x-confirm>
            @elseif ($retry)
                <div class="mt-2">
                    @if ($retry->reason === 'uncertain')<p class="text-soft mb-3">{{ __('order.check.automatic', ['company' => $company]) }}</p>@endif
                    <x-button :variant="$canConfirm ? 'second' : 'main'" wire:click="retry({{ $retry->id }}, false)">{{ __('order.retry') }}</x-button>
                </div>
            @endif
        </x-card>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
        @if ($canConfirm)<x-button data-open="confirm-order">{{ __('order.confirm') }}</x-button>@endif
        @if ($order->status === App\Enums\OrderStatus::Delivered && $order->isCash() && $order->paid_at === null)<x-button :variant="$retry ? 'second' : 'main'" wire:click="pay(true)">{{ __('tracking.mark_paid') }}</x-button>@endif
        <x-button variant="second" href="tel:{{ preg_replace('/[^\d+]/', '', $order->customer_phone) }}"><x-icon name="phone" class="size-5" />{{ __('order.call') }}</x-button>
        @if ($canAutomate)<x-button variant="second" data-open="automate-order">{{ __('order.automate') }}</x-button>@endif
        @if ($canCancel)<x-button variant="second" data-open="cancel-order">{{ __('order.cancel') }}</x-button>@endif
    </div>
    @if ($canAutomate)
        <x-confirm id="automate-order" :title="__('order.automate_title')" :text="__('order.automate_text')">
            <x-button class="sm:min-w-0!" data-close wire:click="automate">{{ __('order.automate_yes') }}</x-button>
        </x-confirm>
    @endif
    @if ($canConfirm)
        <x-confirm id="confirm-order" :title="__('order.confirm_title')" :text="__('order.confirm_text')">
            <x-button class="sm:min-w-0!" data-close wire:click="confirm">{{ __('order.confirm_yes') }}</x-button>
        </x-confirm>
    @endif
    @if ($canCancel)
        <x-confirm id="cancel-order" :title="__('order.cancel_title')" :text="__('order.cancel_text')" :cancel="__('order.cancel_keep')">
            <x-button variant="danger" class="sm:min-w-0!" data-close wire:click="cancel">{{ __('order.cancel_yes') }}</x-button>
        </x-confirm>
    @endif

    <x-card :title="__('ui.journey.label')">
        @php($lines = $journey->lines())
        <x-journey>
            @foreach ($journey->stops() as $stop)
                <x-journey.stop wire:key="stop-{{ $stop['key'] }}" data-key="{{ $stop['key'] }}" :title="$stop['title']" :state="$stop['state']" :icon="$stop['icon']" :time="App\Support\Text::date($stop['at'])">
                    @if ($stop['state'] === 'done' && $stop['at'] === null)<p class="text-small">{{ __('order.not_said') }}</p>@endif
                    @if ($stop['key'] === 'refused')<p>{{ __('order.may_try_again') }}</p>@endif
                    <ul class="flex flex-col gap-1">
                        @foreach ($lines[$stop['key']] ?? [] as $line)
                            <li class="text-small">{{ App\Support\Text::date($line->created_at) }} : {{ __("orders.step.{$line->type}") }}@if ($line->detail) ({{ $line->detail }})@endif</li>
                        @endforeach
                    </ul>
                </x-journey.stop>
            @endforeach
        </x-journey>
    </x-card>

    <x-card id="customer" :title="__('order.customer')">
        @if ($correcting && $canCorrect)
            <form wire:submit="correct" class="flex flex-col gap-5" novalidate>
                <x-customer-fields />
                <div class="flex flex-col gap-3 sm:flex-row">
                    <x-button variant="second" type="submit">{{ __('order.correct_save') }}</x-button>
                    <x-button variant="quiet" wire:click="$set('correcting', false)">{{ __('ui.cancel') }}</x-button>
                </div>
            </form>
        @else
        <dl class="grid gap-4 sm:grid-cols-2">
            @foreach (['name' => $order->customer_name, 'phone' => $order->customer_phone, 'city' => $order->city, 'address' => $order->address] as $word => $value)
                <div><dt class="text-soft text-small">{{ __("order.fields.$word") }}</dt><dd class="font-medium wrap-anywhere">{{ $value }}</dd></div>
            @endforeach
            <div><dt class="text-soft text-small">{{ __('order.store') }}</dt><dd class="font-medium wrap-anywhere">{{ $order->connection->name() }}</dd></div>
        </dl>
        @if ($canCorrect)<x-button variant="quiet" class="mt-3" wire:click="openCorrection">{{ __('order.correct') }}</x-button>@endif
        @endif
    </x-card>

    <x-card id="products" :title="__('order.products')">
        @if ($changing && $canCorrect && $order->isCash())
            <form wire:submit="changeProduct" class="mb-6 flex flex-col gap-5" novalidate>
                <x-input name="product" wire:model="product" :label="__('order.new_product')" autocomplete="off" />
                <div class="grid grid-cols-2 gap-4">
                    <x-input name="quantity" wire:model="quantity" :label="__('stores.new.quantity')" inputmode="numeric" autocomplete="off" />
                    <x-input name="total" wire:model="total" :label="__('order.new_total')" inputmode="decimal" autocomplete="off" />
                </div>
                <div class="flex flex-col gap-3 sm:flex-row">
                    <x-button variant="second" type="submit">{{ __('order.change_save') }}</x-button>
                    <x-button variant="quiet" wire:click="$set('changing', false)">{{ __('ui.cancel') }}</x-button>
                </div>
            </form>
        @endif
        <ul>
            @foreach ($order->items as $item)
                <li class="border-line flex justify-between gap-4 border-t py-3 first:border-t-0 first:pt-0"><span class="min-w-0 wrap-anywhere">{{ $item['quantity'] }} x {{ $item['name'] }}</span>
                    <span class="whitespace-nowrap">{{ $order->price((float) $item['unit_price'] * $item['quantity']) }}</span></li>
            @endforeach
        </ul>
        <p class="border-line flex justify-between gap-4 border-t pt-3 font-semibold"><span>{{ __('order.total') }}</span><span class="whitespace-nowrap">{{ $order->price() }}</span></p>
        @if ($canCorrect && $order->isCash() && ! $changing)<x-button variant="quiet" class="mt-3" wire:click="openChange">{{ __('order.change') }}</x-button>@endif
        @if (! $order->isCash())
            <p class="mt-3" data-money><x-badge tone="ok" icon="check">{{ __('order.already_paid') }}</x-badge></p>
        @elseif ($order->status === App\Enums\OrderStatus::Delivered)
            <p class="mt-3 flex flex-wrap items-center gap-x-3" data-money>
                <x-badge :tone="$order->paid_at ? 'ok' : 'wait'" :icon="$order->paid_at ? 'check' : 'clock'">{{ __($order->paid_at ? 'tracking.received' : 'tracking.to_receive') }}</x-badge>
                @if ($order->paid_at)<span class="text-soft text-small">{{ App\Support\Text::date($order->paid_at) }}</span><x-button variant="quiet" wire:click="pay(false)">{{ __('order.not_paid') }}</x-button>@endif
            </p>
        @endif
    </x-card>

    <x-card :title="__('order.delivery')">
        @if ($order->parcel === null)
            <p class="text-soft">{{ __('order.no_parcel') }}</p>
        @else
            <dl class="grid gap-4 sm:grid-cols-2">
                <div><dt class="text-soft text-small">{{ __('tracking.company') }}</dt><dd class="font-medium wrap-anywhere">{{ $company }}</dd></div>
                <div><dt class="text-soft text-small">{{ __('order.tracking') }}</dt><dd class="font-medium wrap-anywhere">{{ $order->tracking_number ?? __('order.no_tracking') }}</dd></div>
            </dl>
        @endif
    </x-card>

    <x-card :title="__('order.messages')">
        @forelse ($order->messages as $message)
            <div class="mb-4 last:mb-0" wire:key="message-{{ $message->id }}">
                <x-bubble class="wrap-anywhere whitespace-pre-line">{{ $message->text }}</x-bubble>
                <p class="text-soft text-small mt-1">{{ __("order.message.{$message->status}", ['time' => App\Support\Text::date($message->updated_at)]) }} @if (in_array($message->text, $simulated, true))<x-test-mark />@endif</p>
            </div>
        @empty
            <p class="text-soft">{{ __('order.no_message') }}</p>
        @endforelse
    </x-card>

    <x-card :title="__('order.automations')">
        @forelse ($stories as $story)
            <section class="border-line border-t py-4 first-of-type:border-t-0 first-of-type:pt-0 last:pb-0" wire:key="run-{{ $story->run->id }}" data-run>
                <h3 class="font-semibold wrap-anywhere">{{ $story->title() }}</h3>
                <ul class="mt-2 flex flex-col gap-3">
                    @foreach ($story->lines() as $line)
                        <li class="flex gap-3"><x-icon :name="['ok' => 'check', 'problem' => 'alert', 'info' => 'off'][$line['state']]" @class(['mt-0.5 size-5', 'text-ok' => $line['state'] === 'ok', 'text-bad' => $line['state'] === 'problem', 'text-soft' => $line['state'] === 'info']) />
                            <div class="min-w-0"><p>{{ $line['title'] }}</p><p class="text-soft text-small">{{ App\Support\Text::date($line['at']) }} : {{ $line['text'] }}</p></div></li>
                    @endforeach
                </ul>
                <p class="mt-2 font-medium">{{ $story->now() }}</p>
            </section>
        @empty
            <p class="text-soft">{{ __('order.no_automation') }}</p>
        @endforelse
    </x-card>
</div>
