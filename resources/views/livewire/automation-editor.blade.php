@php
    use App\Automations\Definition;
    use App\Automations\Summary;
    $card = fn (?string $problem) => Arr::toCssClasses(['bg-card rounded-card border p-2', 'border-line' => ! $problem, 'border-bad border-2' => $problem]);
@endphp
<div class="gap-section flex flex-col">
    <div>
        <x-button variant="quiet" :href="route('automations')">{{ __('editor.back') }}</x-button>
        <x-heading :title="__('editor.title')" />
    </div>

    <x-input name="name" :label="__('editor.name')" wire:model.live.debounce.500ms="name" maxlength="80" autocomplete="off" />

    <x-card :title="__('editor.summary')">
        <p data-summary class="text-pretty wrap-anywhere">{{ $sentence }}</p>
        <p class="text-soft text-small mt-3" role="status">{{ $savedAt === '' ? __('editor.autosave') : __('editor.saved', ['time' => $savedAt]) }}</p>
    </x-card>

    @if ($automation->active && $changed)
        <section class="bg-sun-pale rounded-card p-card">
            <p class="text-sun-dark font-semibold">{{ __('editor.pending_title') }}</p>
            <p class="mt-1">{{ __('editor.pending_text') }}</p>
        </section>
    @endif

    <section id="problems" tabindex="-1" aria-labelledby="problems-title" @class(['bg-bad-pale rounded-card p-card', 'hidden' => $shown === []])>
        <h2 id="problems-title" class="text-bad flex gap-2 font-semibold"><x-icon name="alert" />{{ trans_choice('editor.problems_title', count($shown)) }}</h2>
        <ul class="mt-2">
            @foreach ($shown as $at => $problem)
                <li wire:key="to-{{ $at }}" class="flex flex-wrap items-center justify-between gap-x-4">
                    <span class="min-w-0 flex-1 basis-56">{{ $problem }}</span>
                    <x-button variant="quiet" wire:click="open('{{ $at }}')" aria-label="{{ __('editor.fix') }} : {{ $problem }}">{{ __('editor.fix') }}</x-button>
                </li>
            @endforeach
        </ul>
    </section>

    <section aria-label="{{ __('editor.content') }}" class="flex flex-col gap-3">
        <div class="{{ $card($shown['when'] ?? null) }}">
            <x-part at="when" :word="__('editor.when')" :problem="$shown['when'] ?? null" :missing="$event === null">{{ Str::ucfirst(Summary::event($draft['start'])) }}</x-part>
        </div>

        @if (count($stores) > 1 || isset($draft['stores']))
            <div class="{{ $card($shown['stores'] ?? null) }}">
                <x-part at="stores" :word="__('editor.stores')" :problem="$shown['stores'] ?? null" :missing="($draft['stores'] ?? null) === []">{{ Str::ucfirst(Summary::stores($draft['stores'] ?? null)) }}</x-part>
            </div>
        @endif

        @foreach ($draft['conditions'] as $i => $condition)
            @php($at = "condition.{$condition['id']}")
            <div wire:key="{{ $at }}" class="{{ $card($shown[$at] ?? null) }}">
                <x-part :at="$at" :word="__($i === 0 ? 'editor.if' : 'editor.and')" :problem="$shown[$at] ?? null">{{ Str::ucfirst(Summary::condition($condition)) }}</x-part>
            </div>
        @endforeach
        @if (count($draft['conditions']) < Definition::MAX_CONDITIONS)
            <div><x-button variant="quiet" wire:click="open('add-condition')" data-part="add-condition" aria-haspopup="dialog">{{ __($draft['conditions'] === [] ? 'editor.add_condition' : 'editor.add_other_condition') }}</x-button></div>
        @endif

        <ol wire:sort="sort" aria-label="{{ __('editor.steps_label') }}" class="flex flex-col gap-3 empty:hidden">
            @foreach ($draft['steps'] as $i => $step)
                @php($at = "step.{$step['id']}")
                <li wire:key="{{ $at }}" wire:sort:item="{{ $step['id'] }}" data-step class="{{ $card($shown[$at] ?? null) }}">
                    <div class="flex items-center gap-1">
                        <span wire:sort:handle aria-hidden="true" title="{{ __('editor.drag') }}" class="text-soft flex min-h-touch w-6 shrink-0 cursor-grab touch-none items-center justify-center"><x-icon name="grip" class="size-5" /></span>
                        <div class="min-w-0 flex-1"><x-part :at="$at" :word="Str::ucfirst(rtrim(__($i === 0 ? 'editor.then' : 'editor.link.'.Summary::link($draft, $i)), ','))" :problem="$shown[$at] ?? null">{{ Str::ucfirst(Summary::step($step)) }}</x-part></div>
                        @if (count($draft['steps']) > 1)
                            <div class="flex shrink-0 flex-col">
                                @foreach ([-1 => 'up', 1 => 'down'] as $by => $way)
                                    <button type="button" wire:click="move('{{ $step['id'] }}', {{ $by }})" data-move="{{ $step['id'] }}:{{ $by }}" aria-label="{{ __("editor.$way", ['position' => $i + 1]) }}" @disabled($by < 0 ? $i === 0 : $i === count($draft['steps']) - 1)
                                        class="size-touch rounded-control text-brand hover:bg-brand-pale flex cursor-pointer items-center justify-center disabled:cursor-default disabled:text-edge"><x-icon :name="$way" /></button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
        @if ($draft['steps'] === [])
            <p class="text-soft">{{ __('editor.no_step') }}</p>
        @endif
        @if (count($draft['steps']) < Definition::MAX_STEPS)
            <div><x-button variant="second" wire:click="open('add')" data-part="add" aria-haspopup="dialog">{{ __('editor.add_step') }}</x-button></div>
        @else
            <p class="text-soft text-small">{{ __('editor.full', ['max' => Definition::MAX_STEPS]) }}</p>
        @endif
        <p class="sr-only" role="status">{{ $spoken }}</p>
    </section>

    <div class="flex flex-col gap-3">
        @if ($replaced !== [] && ! $automation->active)
            <p class="text-soft">{{ __('editor.replaces', ['name' => implode(', ', $replaced)]) }}</p>
        @endif
        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            @if (! $automation->active)
                <x-button wire:click="apply">{{ __('editor.turn_on') }}</x-button>
            @elseif ($changed)
                <x-button wire:click="apply">{{ __('editor.apply') }}</x-button>
            @endif
            <x-button variant="second" :href="route('automations.test', $automation->id)">{{ __('test.button') }}</x-button>
            @if ($changed && $automation->version_id !== null)
                <x-button variant="second" data-open="forget">{{ __('editor.forget') }}</x-button>
            @endif
        </div>
        <p class="text-soft text-small">{{ __($automation->active ? 'editor.active_note' : 'editor.off_note') }}</p>
    </div>

    <x-confirm id="forget" :title="__('editor.forget_title')" :text="__('editor.forget_text')" :cancel="__('editor.forget_no')">
        <x-button variant="danger" class="sm:min-w-0!" data-close wire:click="forget">{{ __('editor.forget_yes') }}</x-button>
    </x-confirm>

    <dialog id="panel" wire:ignore.self aria-labelledby="panel-title" x-on:close="$wire.$commit()"
        class="bg-card text-ink shadow-window sm:rounded-card max-sm:rounded-t-card m-auto w-full max-w-none max-sm:mb-0 sm:max-w-md md:has-[[data-wide]]:max-w-4xl">
        <div class="p-5" data-panel="{{ $panel }}">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 id="panel-title" tabindex="-1" class="text-lead font-semibold outline-none">{{ $panel === '' ? '' : __('editor.panel.'.($part['do'] ?? $part['field'] ?? $panel)) }}</h2>
                <button type="button" data-close aria-label="{{ __('ui.close') }}" class="size-touch rounded-control text-soft hover:bg-page flex shrink-0 cursor-pointer items-center justify-center"><x-icon name="cross" /></button>
            </div>
            <div wire:key="panel-{{ $panel }}" class="flex flex-col gap-4">
                @include('livewire.automation-panel')
            </div>
        </div>
    </dialog>
</div>
