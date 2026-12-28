{{-- state: done, current, problem, ended, skipped or next --}}
@props(['title', 'state' => 'done', 'time' => null, 'icon' => null])
<li data-stop="{{ $state }}" {{ $attributes->class('group relative flex gap-4 pb-6 last:pb-0') }} @if ($state === 'current') aria-current="step" @endif>
    {{-- The road to the next stop: solid once travelled, dotted ahead. --}}
    <span aria-hidden="true" @class([
        'absolute top-8 bottom-0 left-[15px] border-l-2 group-last:hidden',
        'border-brand' => $state === 'done', 'border-edge border-dotted' => $state !== 'done',
    ])></span>
    <span @class([
        'relative flex size-8 shrink-0 items-center justify-center rounded-full',
        'bg-brand text-white' => $state === 'done',
        'border-brand bg-brand-pale text-brand ring-brand-pale border-2 ring-4' => $state === 'current',
        'bg-bad text-white' => $state === 'problem',
        'bg-ink text-white' => $state === 'ended',
        'border-edge bg-card text-soft border-2 border-dotted' => $state === 'next',
        'border-edge bg-card text-soft border-2' => $state === 'skipped',
    ])><x-icon :name="$icon ?? ['done' => 'check', 'current' => 'pin', 'problem' => 'alert', 'ended' => 'off', 'skipped' => 'off', 'next' => 'clock'][$state]" class="size-4.5" /></span>
    <div class="min-w-0 flex-1 pt-1">
        <p class="flex flex-wrap items-baseline justify-between gap-x-3">
            <span @class(['font-semibold', 'text-soft' => in_array($state, ['next', 'skipped'], true)])>{{ $title }}<span class="sr-only"> ({{ __("ui.journey.$state") }})</span></span>
            @if ($time)<span class="text-soft text-small">{{ $time }}</span>@endif
        </p>
        @if ($slot->isNotEmpty())
            <div class="text-soft mt-1">{{ $slot }}</div>
        @endif
    </div>
</li>
