{{-- Good or bad news after an action. Bad news always says what to do next. --}}
@props(['title', 'tone' => 'ok'])
<div role="{{ $tone === 'bad' ? 'alert' : 'status' }}" {{ $attributes->class([
    'rounded-card p-card flex gap-3',
    'bg-ok-pale text-ok' => $tone === 'ok', 'bg-bad-pale text-bad' => $tone === 'bad',
]) }}>
    <x-icon :name="$tone === 'bad' ? 'alert' : 'check'" />
    <div class="min-w-0">
        <p class="font-semibold">{{ $title }}</p>
        @if ($slot->isNotEmpty())
            <div class="text-ink mt-1">{{ $slot }}</div>
        @endif
    </div>
</div>
