{{-- The text on one side, what will be read on the other. Below 768 px, two tabs. --}}
@php
    use App\Automations\Definition;
    use App\Automations\Starters;
    use App\Automations\Words;
    $words = Words::all();
    $tracked = $event?->isAfterParcel() || collect($draft['steps'])->takeUntil(fn ($step) => $step['id'] === $part['id'])->contains('do', 'create_parcel');
    $starters = Starters::for($kind, $event);
    $tab = 'min-h-touch rounded-control flex-1 cursor-pointer px-4 font-semibold aria-selected:bg-card aria-selected:text-brand aria-selected:shadow-sm text-soft';
@endphp
<div data-wide x-data="{ tab: 'text', go(name) { this.tab = name; this.$nextTick(() => document.getElementById('tab-' + name).focus()) } }" class="grid gap-6 md:grid-cols-2">
    <div role="tablist" aria-label="{{ __('editor.message.tabs') }}" class="bg-page rounded-control flex gap-1 p-1 md:hidden"
        x-on:keydown.right.prevent="go(tab === 'text' ? 'preview' : 'text')" x-on:keydown.left.prevent="go(tab === 'text' ? 'preview' : 'text')">
        @foreach (['text', 'preview'] as $name)
            <button type="button" role="tab" id="tab-{{ $name }}" aria-controls="side-{{ $name }}" class="{{ $tab }}" x-on:click="tab = '{{ $name }}'"
                x-bind:aria-selected="tab === '{{ $name }}' ? 'true' : 'false'" x-bind:tabindex="tab === '{{ $name }}' ? 0 : -1">{{ __("editor.message.$name") }}</button>
        @endforeach
    </div>

    <div role="tabpanel" id="side-text" aria-label="{{ __('editor.message.text') }}" class="flex min-w-0 flex-col gap-4" x-bind:class="tab === 'text' || 'max-md:hidden'">
        <div>
            <x-textarea name="form.text" wire:model.live.debounce.400ms="form.text" :label="__('editor.text.'.$kind)" aria-describedby="text-count"
                :words="array_values($tracked ? $words : array_diff_key($words, ['{livreur}' => 1, '{suivi}' => 1]))" :words-label="__('editor.words_label')">
                <p id="text-count" class="text-soft text-small mt-1 text-right">
                    <span data-count x-text="[...($wire.form.text ?? '')].length" x-bind:class="[...($wire.form.text ?? '')].length > {{ Definition::MAX_TEXT }} && 'text-bad font-semibold'">{{ mb_strlen(is_string($form['text'] ?? null) ? $form['text'] : '') }}</span>
                    {{ __('editor.message.count', ['max' => number_format(Definition::MAX_TEXT, 0, ',', "\u{a0}")]) }}
                </p>
            </x-textarea>
            <p class="text-soft text-small mt-2">{{ __($kind === 'alert_seller' ? 'editor.message.missing_alert' : 'editor.message.missing') }} @unless ($tracked){{ __('editor.message.after_parcel') }}@endunless</p>
        </div>

        @if ($starters !== [])
            <details class="border-line rounded-control border">
                <summary class="min-h-touch text-brand flex cursor-pointer items-center px-4 font-semibold">{{ __('editor.message.starters') }}</summary>
                <div class="flex flex-col gap-2 px-3 pb-3">
                    @foreach ($starters as $i => $starter)
                        <button type="button" wire:click="useStarter({{ $i }})" data-starter="{{ $starter['language'] }}" class="border-line rounded-control hover:border-brand cursor-pointer border px-4 py-3 text-left">
                            <span class="mb-1.5 flex flex-wrap gap-2">
                                <x-badge>{{ __("editor.message.{$starter['language']}") }}</x-badge>
                                @if ($starter['review'])<x-badge tone="wait" icon="alert">{{ __('editor.message.review') }}</x-badge>@endif
                            </span>
                            <span dir="auto" class="text-small block">{{ Words::show($starter['text']) }}</span>
                        </button>
                    @endforeach
                    @if (collect($starters)->contains('review', true))<p class="text-soft text-small">{{ __('editor.message.review_text') }}</p>@endif
                </div>
            </details>
        @endif
        @if ($before !== [])
            <div role="status" class="bg-ok-pale rounded-control flex flex-wrap items-center justify-between gap-x-4 px-4">
                <span class="text-ok font-medium">{{ __('editor.message.used') }}</span>
                <x-button variant="quiet" wire:click="undoStarter">{{ __('editor.message.undo') }}</x-button>
            </div>
        @endif

        @if ($kind === 'ask')
            <fieldset class="grid grid-cols-2 gap-3">
                <legend class="mb-2 font-medium">{{ __('editor.message.buttons') }}</legend>
                @foreach (['yes', 'no', 'change', 'call'] as $button)
                    <div class="{{ in_array($button, ['change', 'call'], true) ? 'col-span-2' : '' }}">
                        <x-input :name="'form.'.$button" wire:model.live.debounce.400ms="form.{{ $button }}" :label="__('editor.'.$button)" :help="in_array($button, ['change', 'call'], true) ? __('editor.'.$button.'_help') : null" :maxlength="Definition::MAX_BUTTON" autocomplete="off" dir="auto" />
                    </div>
                @endforeach
            </fieldset>
            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 font-medium">{{ __('editor.after_question') }}</legend>
                <x-option name="wait" wire:model.live="form.wait" value="1" :note="__('editor.wait_yes_note')">{{ __('editor.wait_yes') }}</x-option>
                <x-option name="wait" wire:model.live="form.wait" value="0" :note="__('editor.wait_no_note')">{{ __('editor.wait_no') }}</x-option>
            </fieldset>
        @endif
    </div>

    <div role="tabpanel" id="side-preview" aria-label="{{ __('editor.message.preview') }}" class="min-w-0" x-bind:class="tab === 'preview' || 'max-md:hidden'">
        <p class="text-soft text-small mb-3">{{ __($kind === 'alert_seller' ? 'editor.preview_alert' : 'editor.preview') }}</p>
        @if ($kind === 'alert_seller')
            <x-bubble data-preview class="wrap-anywhere whitespace-pre-line">{{ $example }}</x-bubble>
        @else
            <x-phone :shop="auth()->user()->shop_name ?: __('messages.missing.boutique')" :label="__('editor.message.preview')" :buttons="$kind === 'ask' ? array_filter(Definition::buttons($part)) : []">{{ $example }}</x-phone>
        @endif
    </div>
</div>
