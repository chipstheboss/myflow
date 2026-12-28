@php($checking = $connection?->check_started_at !== null)
{{-- These problems are solved with a step of the guide. --}}
@php($form = ! $checking && ($connection === null || $replacing || (! $checked && $connection->problem !== null) || in_array($connection->problem, ['wa_rejected', 'wa_number', 'wa_pin', 'wa_secret'], true)))
<div class="gap-section flex flex-col">
    <x-heading :title="__('whatsapp.title')" :intro="__('whatsapp.intro')" />

    @if ($connection)
        <x-card class="flex flex-col gap-4">
            @if ($checking)
                <div wire:poll.1s="look"><x-loading :text="__('whatsapp.checking')" /></div>
            @elseif ($checked && $connection->listening_at === null && $connection->issue() === null)
                <p class="flex gap-2 font-semibold"><x-icon name="clock" class="text-brand" />{{ __('whatsapp.almost') }}</p>
            @else
                <x-connection :$connection words="connections.state_courier" />
                @if ($connection->problem)
                    <div><x-button variant="second" wire:click="checkAgain">{{ __('whatsapp.check_again') }}</x-button></div>
                @endif
            @endif
        </x-card>
    @endif

    @if ($checked && ! $checking && $connection->listening_at === null)
        <x-card :title="__('whatsapp.last.title')">
            <div class="flex flex-col gap-5" wire:poll.3s="look">
                <ol class="ml-5 flex list-decimal flex-col gap-2">
                    @foreach (__('whatsapp.last.steps') as $line)<li>{{ $line }}</li>@endforeach
                </ol>
                <x-copy name="news-address" :label="__('whatsapp.last.address')" :value="route('whatsapp.news', $connection->public_id)" />
                <x-copy name="news-code" :label="__('whatsapp.last.code')" :value="$connection->credentials['check']" />
                <p class="text-soft">{{ __('whatsapp.last.wait') }}</p>
            </div>
        </x-card>
    @endif

    @if ($texts->isNotEmpty())
        <x-card :title="__('whatsapp.texts.title')">
            <p class="text-soft mb-4">{{ __('whatsapp.texts.intro') }}</p>
            <ul @if ($texts->contains(fn ($one) => $one['template']->status !== 'approved' && $one['template']->status !== 'rejected')) wire:poll.15s="look" @endif>
                @foreach ($texts as $one)
                    @php($status = in_array($one['template']->status, ['approved', 'rejected'], true) ? $one['template']->status : 'waiting')
                    <li wire:key="text-{{ $loop->index }}" data-text="{{ $status }}" class="border-line flex flex-col items-start gap-2 border-t py-4 first:border-t-0 first:pt-0 last:pb-0">
                        <x-badge :tone="['approved' => 'ok', 'rejected' => 'bad', 'waiting' => 'wait'][$status]" :icon="['approved' => 'check', 'rejected' => 'alert', 'waiting' => 'clock'][$status]">{{ __("whatsapp.texts.$status") }}</x-badge>
                        <p dir="auto" class="w-full wrap-anywhere whitespace-pre-line">{{ App\Automations\Words::show($one['template']->text) }}</p>
                        @if ($status === 'rejected')<p class="text-small">{{ __('whatsapp.texts.rejected_help') }}</p>@endif
                        <x-button variant="quiet" :href="route('automations.edit', $one['automation'])" aria-label="{{ __('whatsapp.texts.change') }} : {{ $one['automation']->title() }}">{{ __('whatsapp.texts.change') }}</x-button>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @elseif ($ready)
        <x-card :title="__('whatsapp.texts.title')">
            <p class="mb-4">{{ __('whatsapp.texts.none') }}</p>
            <x-button :href="route('automations')">{{ __('whatsapp.texts.choose') }}</x-button>
        </x-card>
    @endif

    @if ($form)
        <section aria-labelledby="guide" class="flex flex-col gap-4">
            <div>
                <h2 id="guide" class="text-lead font-semibold">{{ __('whatsapp.guide.title') }}</h2>
                <p class="text-soft mt-1">{{ __('whatsapp.guide.intro') }}</p>
            </div>
            <x-card :title="__('whatsapp.guide.before')">
                <ul class="ml-5 flex list-disc flex-col gap-2">
                    @foreach (__('whatsapp.guide.needs') as $line)<li>{{ $line }}</li>@endforeach
                </ul>
            </x-card>
            @foreach (__('whatsapp.guide.steps') as $number => $step)
                <x-card :title="($number + 1).'. '.$step['title']">
                    <ol class="ml-5 flex list-decimal flex-col gap-2">
                        @foreach ($step['do'] as $line)<li>{{ $line }}</li>@endforeach
                    </ol>
                    @isset($step['link'])
                        <x-button variant="quiet" class="mt-3" :href="$step['link'][1]" target="_blank" rel="noopener noreferrer">{{ $step['link'][0] }}</x-button>
                    @endisset
                </x-card>
            @endforeach
        </section>

        <form wire:submit="check" class="flex flex-col gap-5" novalidate>
            <h2 class="text-lead font-semibold">{{ __('whatsapp.form.title') }}</h2>
            @if ($connection)<p class="text-soft">{{ __('whatsapp.form.keep') }}</p>@endif
            @foreach (['number_id', 'account_id', 'secret', 'key', 'pin'] as $field)
                <x-input name="access.{{ $field }}" wire:model="access.{{ $field }}" :type="in_array($field, ['number_id', 'account_id'], true) ? 'text' : 'password'"
                    :inputmode="in_array($field, ['secret', 'key'], true) ? 'text' : 'numeric'" autocomplete="off" :label="__('whatsapp.form.'.$field.'.0')" :help="__('whatsapp.form.'.$field.'.1')" />
            @endforeach
            <x-button type="submit">
                <span wire:loading.remove wire:target="check">{{ __('whatsapp.form.save') }}</span>
                <span wire:loading wire:target="check">{{ __('whatsapp.checking') }}</span>
            </x-button>
        </form>
    @endif

    <div class="flex flex-col gap-3">
        @if ($connection && ! $checking && ! $form)
            <x-button variant="quiet" class="self-start" wire:click="$set('replacing', true)">{{ __('whatsapp.replace') }}</x-button>
        @endif
        <x-button variant="quiet" class="self-start" :href="route('settings.connections')">{{ __('couriers.connect.settings') }}</x-button>
        @if ($connection)
            <x-button variant="quiet" class="self-start" data-open="disconnect">{{ __('whatsapp.disconnect.open') }}</x-button>
            <x-confirm id="disconnect" :title="__('whatsapp.disconnect.title')" :text="__($connection->live_since ? 'whatsapp.disconnect.text' : 'whatsapp.disconnect.text_early')">
                <x-button variant="danger" wire:click="disconnect" data-close>{{ __('whatsapp.disconnect.yes') }}</x-button>
            </x-confirm>
        @endif
    </div>
</div>
