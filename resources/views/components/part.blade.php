{{-- One part of the automation: the word that ties it to the sentence, then what to press to change it. --}}
@props(['at', 'word', 'problem' => null, 'missing' => false])
<button type="button" wire:click="open('{{ $at }}')" data-part="{{ $at }}" aria-haspopup="dialog" @if ($problem) aria-describedby="problem-{{ $at }}" @endif
    {{ $attributes->class('min-h-touch rounded-control hover:bg-brand-pale flex w-full min-w-0 cursor-pointer flex-col px-3 py-2 text-left data-loading:opacity-60') }}>
    <span class="text-brand text-small font-semibold">{{ $word }}</span>
    <span @class(['font-medium underline decoration-dotted underline-offset-4 wrap-anywhere', 'text-soft' => $missing])>{{ $slot }}</span>
</button>
@if ($problem)
    <p id="problem-{{ $at }}" class="text-bad text-small flex gap-2 px-3 pb-2 font-medium"><x-icon name="alert" class="size-5" />{{ $problem }}</p>
@endif
