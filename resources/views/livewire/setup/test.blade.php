@php($waiting = in_array($order?->status->value, ['awaiting_reply'], true))
<div>
    <h1>{{ __('setup.test.heading') }}</h1>
    <p class="mt-2 font-semibold">{{ __("automations.{$automation->template}.name") }}</p>
    <p class="text-soft mt-1">{{ __('setup.test.intro') }}</p>
</div>

@if ($order === null)
    <button wire:click="startTest" class="btn-main">{{ __('setup.test.start') }}</button>
@else
    <section class="card" @unless ($finished) wire:poll.1s @endunless>
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="font-semibold">{{ $order->number }} <span class="bg-sun ml-1 rounded px-1.5 text-sm">{{ __('orders.test') }}</span></p>
                <p class="text-soft text-sm">{{ $order->customer_name }}, {{ $order->city }}</p>
            </div>
            <p class="shrink-0 font-semibold">{{ __('orders.amount', ['total' => $order->amount()]) }}</p>
        </div>
        <p role="status" data-status="{{ $order->status->value }}" class="bg-brand-pale mt-3 inline-block rounded-full px-3 py-1 text-sm font-semibold">{{ $order->status->label() }}</p>

        <ol class="border-brand mt-4 ml-1.5 flex flex-col gap-4 border-l-2">
            @foreach ($order->steps as $line)
                <li wire:key="step-{{ $line->id }}" class="relative pl-5">
                    <span aria-hidden="true" class="bg-brand absolute top-1.5 -left-[7px] size-3 rounded-full"></span>
                    <p class="font-medium">{{ __("orders.step.{$line->type}") }}</p>
                    @if ($line->text)
                        <p class="bg-ok-pale mt-2 rounded-xl rounded-tl-none p-3 text-sm">{{ $line->text }}</p>
                    @endif
                    @if ($line->type === 'parcel_created')
                        <p class="text-soft text-sm">{{ __('orders.tracking', ['number' => $order->tracking_number]) }}</p>
                    @endif
                </li>
            @endforeach
        </ol>
        @unless ($waiting || $finished)
            <p class="text-soft mt-4">{{ __('setup.test.working') }}</p>
        @endunless
    </section>

    @if ($waiting)
        <section class="flex flex-col gap-3">
            <h2>{{ __('setup.test.question') }}</h2>
            <button wire:click="reply(true)" class="btn-main">{{ __('setup.test.yes') }}</button>
            <button wire:click="reply(false)" class="btn-second">{{ __('setup.test.no') }}</button>
            @if ($automation->actionsFor('no_reply'))
                <button wire:click="noReply" class="btn-second">{{ __('setup.test.silent') }}</button>
            @endif
        </section>
    @endif

    @if ($finished)
        <p role="status" class="font-semibold">✓ {{ __('setup.test.done') }}</p>
        @if ($automation->active)
            <p>{{ __('setup.test.already_active') }}</p>
            <a class="btn-main" href="{{ route('home') }}">{{ __('setup.test.home') }}</a>
        @elseif ($courierMissing)
            <div class="card">
                <p class="font-semibold">{{ __('setup.test.courier_missing') }}</p>
                <a class="btn-main mt-4" href="{{ route('setup', 3) }}">{{ __('setup.test.courier_link') }}</a>
                <a class="btn-link mt-2" href="{{ route('setup', 4) }}">{{ __('setup.test.other_link') }}</a>
            </div>
        @else
            <div>
                <button wire:click="activate" class="btn-main">{{ __('setup.test.activate') }}</button>
                @if ($store?->state()->value !== 'connected')
                    <p class="text-soft mt-2 text-sm">{{ __('setup.test.store_missing') }}</p>
                @endif
            </div>
        @endif
        <button wire:click="startTest" class="btn-second">{{ __('setup.test.restart') }}</button>
    @endif
@endif
