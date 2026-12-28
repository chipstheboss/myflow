@php($waiting = $order?->status->value === 'awaiting_reply')
<x-heading :title="__('setup.test.heading')" :intro="__('setup.test.intro')">
    <p class="mt-3 font-semibold">{{ $automation->title() }}</p>
</x-heading>

@if ($order === null)
    <x-button wire:click="startTest">{{ __('setup.test.start') }}</x-button>
@else
    <x-card :attributes="new \Illuminate\View\ComponentAttributeBag($finished ? [] : ['wire:poll.1s' => ''])">
        <div class="mb-5 flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
            <div>
                <p class="font-semibold">{{ $order->number }} <x-test-mark /></p>
                <p class="text-soft text-small">{{ $order->customer_name }}, {{ $order->city }}, {{ $order->price() }}</p>
            </div>
            <div role="status"><x-status :status="$order->status" /></div>
        </div>
        <x-journey>
            @foreach ($order->steps as $line)
                @php($last = $loop->last && ! $finished)
                <x-journey.stop wire:key="step-{{ $line->id }}" :title="__('orders.step.'.$line->type)" :state="$last ? 'current' : 'done'"
                    :time="$line->created_at->timezone('Africa/Casablanca')->format('H:i')">
                    @if ($line->text)<x-bubble>{{ $line->text }}</x-bubble>@endif
                    @if ($line->detail){{ $line->detail }}.@endif
                    @if ($line->type === 'parcel_created'){{ __('orders.tracking', ['number' => $order->tracking_number]) }}@endif
                </x-journey.stop>
            @endforeach
        </x-journey>
        @unless ($waiting || $finished)
            <x-loading class="mt-5" :text="__('setup.test.working')" />
        @endunless
    </x-card>

    @if ($waiting)
        <section class="flex flex-col gap-3" aria-labelledby="question">
            <h2 id="question" class="text-lead font-semibold">{{ __('setup.test.question') }}</h2>
            <x-button wire:click="reply(true)">{{ __('setup.test.yes') }}</x-button>
            <x-button variant="second" wire:click="reply(false)">{{ __('setup.test.no') }}</x-button>
            @if (collect($automation->definition()->steps())->contains(fn ($step) => isset($step['change'])))
                <x-button variant="second" wire:click="askChange">{{ __('setup.test.change') }}</x-button>
            @endif
            @if ($automation->definition()->has('wait'))
                <x-button variant="second" wire:click="noReply">{{ __('setup.test.silent') }}</x-button>
            @endif
        </section>
    @endif

    @if ($finished)
        @if ($courierMissing)
            <x-message :title="__('setup.test.done')" />
            <x-card :title="__('setup.test.courier_missing')">
                <div class="flex flex-col gap-3">
                    <x-button :href="route('setup', 3)">{{ __('setup.test.courier_link') }}</x-button>
                    <x-button variant="quiet" :href="route('setup', 4)">{{ __('setup.test.other_link') }}</x-button>
                </div>
            </x-card>
        @else
            <x-message :title="__('setup.test.done')">@if ($store?->state()->value !== 'connected'){{ __('setup.test.store_missing') }}@endif</x-message>
            <x-button wire:click="activate">{{ __('setup.test.activate') }}</x-button>
        @endif
        <x-button variant="second" wire:click="startTest">{{ __('setup.test.restart') }}</x-button>
    @endif
@endif
