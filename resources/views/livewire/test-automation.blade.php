<div class="gap-section flex flex-col">
    <div>
        <x-button variant="quiet" :href="route('automations.edit', $automation->id)">{{ __('test.back') }}</x-button>
        <x-heading :title="__('test.title')"><p class="mt-1 font-semibold wrap-anywhere">{{ $automation->title() }}</p></x-heading>
        <p class="bg-brand-pale text-ink rounded-control mt-4 px-4 py-3"><x-test-mark /> {{ __('test.safe') }}</p>
        @if ($order === null && $automation->active && $automation->draft !== null)
            <p class="text-soft mt-3">{{ __('test.pending') }}</p>
        @endif
    </div>

    @if ($order === null)
        <x-card>
            <h2 id="order-form" tabindex="-1" class="text-lead font-semibold outline-none">{{ __('test.form.title') }}</h2>
            <p class="text-soft mt-1 mb-5">{{ __('test.form.help') }}</p>
            <form wire:submit="start" class="flex flex-col gap-5">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-input name="form.client" wire:model="form.client" :label="__('test.form.client')" autocomplete="off" />
                    <x-input name="form.produit" wire:model="form.produit" :label="__('test.form.produit')" autocomplete="off" />
                    <x-input name="form.total" wire:model="form.total" :label="__('test.form.total')" inputmode="decimal" autocomplete="off" />
                    <x-input name="form.ville" wire:model="form.ville" :label="__('test.form.ville')" autocomplete="off" />
                </div>
                <x-input name="form.adresse" wire:model="form.adresse" :label="__('test.form.adresse')" autocomplete="off" />
                <p class="text-soft text-small">{{ __('test.form.phone') }}</p>
                <div><x-button type="submit">{{ __('test.form.start') }}</x-button></div>
            </form>
        </x-card>
    @else
        <x-card data-test-order>
            <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                <div class="min-w-0">
                    <p class="font-semibold">{{ $order->number }} <x-test-mark /></p>
                    <p class="text-soft text-small wrap-anywhere">{{ $order->customer_name ?: __('test.no_name') }}, {{ $order->city ?: __('test.no_city') }}, {{ $order->price() }}</p>
                    {{-- While the parcel is being created, it has no status yet --}}
                    @if ($order->parcel?->delivery_status)
                        <p class="text-soft text-small">{{ __('test.tracking', ['status' => Str::lcfirst(__('couriers.status.'.$order->parcel->delivery_status->value)), 'number' => $order->tracking_number]) }}</p>
                    @endif
                </div>
                <div role="status"><x-status :status="$order->status" /></div>
            </div>
        </x-card>

        <section aria-labelledby="progress" @if ($report->working) wire:poll.1s @endif>
            <h2 id="progress" tabindex="-1" class="text-lead mb-3 font-semibold outline-none">{{ __('test.progress') }}</h2>
            <x-card>
                <x-journey :aria-label="__('test.progress')">
                    @foreach ($report->stops() as $i => $stop)
                        <x-journey.stop wire:key="stop-{{ $order->id }}-{{ $i }}" :title="$stop['title']" :state="$stop['state']">
                            @if ($stop['text'])<p>{{ $stop['text'] }}</p>@endif
                            @if ($stop['message'] !== null)<x-bubble class="mt-2 wrap-anywhere whitespace-pre-line">{{ $stop['message'] }}</x-bubble>@endif
                            @if ($stop['buttons'] !== [])
                                <ul class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($stop['buttons'] as $button)<li dir="auto" class="border-line rounded-control text-small border px-3 py-1.5">{{ $button }}</li>@endforeach
                                </ul>
                            @endif
                            @if ($stop['answer'])<p class="text-ink mt-2">{{ $stop['answer'] }}</p>@endif
                        </x-journey.stop>
                    @endforeach
                </x-journey>
            </x-card>
        </section>

        @if ($report->finished)
            <x-message :title="__('test.finished')">{{ __($report->moves === [] ? 'test.finished_text' : 'test.finished_moves') }}</x-message>
        @endif

        @if ($report->answers !== [] || $report->canStaySilent)
            <section aria-labelledby="client" class="flex flex-col gap-3">
                <h2 id="client" class="text-lead font-semibold">{{ __('test.client.title') }}</h2>
                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                    @foreach ($report->answers as $answer => $words)
                        <x-button :variant="$answer === 'yes' ? 'main' : 'second'" wire:click="reply('{{ $answer }}')" dir="auto">{{ $words }}</x-button>
                    @endforeach
                    @if ($report->canStaySilent)
                        <x-button variant="second" wire:click="silent">{{ __('test.client.silent') }}</x-button>
                    @endif
                </div>
            </section>
        @endif

        @if ($report->moves !== [])
            <section aria-labelledby="parcel" class="flex flex-col gap-3">
                <h2 id="parcel" class="text-lead font-semibold">{{ __('test.parcel.title') }}</h2>
                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                    @foreach ($report->moves as $move)
                        <x-button :variant="$loop->first && $report->answers === [] ? 'main' : 'second'" wire:click="move('{{ $move->value }}')">{{ __("test.parcel.{$move->value}") }}</x-button>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <x-button :variant="$report->finished && $report->moves === [] && $report->answers === [] ? 'main' : 'second'" wire:click="start">{{ __('test.restart') }}</x-button>
            <x-button variant="second" wire:click="change">{{ __('test.change') }}</x-button>
        </div>
    @endif
</div>
