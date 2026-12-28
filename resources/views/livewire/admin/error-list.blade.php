{{-- $errors is taken by Laravel: the list is $incidents. $choices says what can be done with each. --}}
@php($title = $showShop ? 'h2' : 'h3')
<ul class="grid gap-4 lg:grid-cols-2" @if (in_array('busy', $choices, true)) wire:poll.5s @endif>
    @foreach ($incidents as $incident)
        @php($shop = $incident->seller->shop_name ?: __('admin.clients.no_shop'))
        @php($choice = $choices[$incident->id])
        @php([$what, $next] = $incident->words())
        <li wire:key="error-{{ $incident->id }}" class="bg-card border-line rounded-card p-card flex flex-col border" data-error="{{ $incident->id }}">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                <{{ $title }} class="flex items-center gap-2 font-semibold"><x-icon :name="$incident->type->icon()" class="size-5" />{{ $incident->type->label() }} @if ($incident->is_test)<x-test-mark />@endif</{{ $title }}>
                @if ($incident->resolved_at)
                    <x-badge tone="ok" icon="check">{{ __('admin.errors.state.resolved') }}</x-badge>
                @elseif ($choice === 'busy')
                    <x-badge tone="wait" icon="clock">{{ __('admin.errors.state.busy') }}</x-badge>
                @else
                    <x-badge tone="bad" icon="alert">{{ __('admin.errors.state.open') }}</x-badge>
                @endif
            </div>
            @if ($showShop)<p class="wrap-anywhere"><a href="{{ route('admin.client', $incident->seller_id) }}" class="text-brand min-h-touch inline-flex min-w-12 items-center font-semibold underline underline-offset-4">{{ $shop }}</a></p>@endif
            <p @class(['wrap-anywhere', 'mt-2' => ! $showShop])>{{ $what }}</p>
            @unless ($incident->resolved_at)<p class="text-soft mt-1 wrap-anywhere">{{ $next }}</p>@endunless
            <p class="text-soft text-small mt-3 wrap-anywhere">{{ App\Support\Text::date($incident->last_at) }}@if ($incident->order), {{ __('admin.errors.order', ['number' => $incident->order->number]) }}@endif</p>
            <p class="text-soft text-small">{{ $incident->attempts === null ? __('admin.errors.attempts_unknown') : trans_choice('admin.errors.attempts', $incident->attempts) }}</p>
            @unless ($incident->resolved_at)
                <div class="border-line mt-4 flex flex-wrap gap-x-6 border-t pt-2">
                    @if ($choice !== 'none')
                        <x-button variant="quiet" wire:click="retry({{ $incident->id }})" :disabled="$choice === 'busy'">{{ __($choice === 'busy' ? 'admin.errors.retrying' : 'admin.errors.retry') }}<span class="sr-only"> {{ $incident->type->label() }}, {{ $shop }}</span></x-button>
                    @endif
                    <x-button variant="quiet" data-open="resolve-{{ $incident->id }}">{{ __('admin.errors.resolve') }}<span class="sr-only"> {{ $incident->type->label() }}, {{ $shop }}</span></x-button>
                </div>
                <x-confirm id="resolve-{{ $incident->id }}" :title="__('admin.errors.resolve_title')" :text="__('admin.errors.resolve_text')">
                    <x-button class="sm:min-w-0!" data-close wire:click="resolve({{ $incident->id }})">{{ __('admin.errors.resolve_yes') }}</x-button>
                </x-confirm>
            @endunless
        </li>
    @endforeach
</ul>
