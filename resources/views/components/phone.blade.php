{{-- A message as it would look on the customer's phone. Drawn for MyFlow: nothing on it can be pressed. --}}
@props(['shop', 'label', 'buttons' => []])
<figure aria-label="{{ $label }}" {{ $attributes->class('border-ink bg-page rounded-card mx-auto flex w-full max-w-80 flex-col overflow-hidden border-6') }}>
    <figcaption class="bg-brand flex items-center gap-2 px-4 py-3 font-semibold text-white"><x-icon name="message" class="size-5" /><span class="min-w-0 wrap-anywhere">{{ $shop }}</span></figcaption>
    <div class="flex min-h-72 flex-1 flex-col gap-2 p-4">
        <x-bubble data-preview class="wrap-anywhere whitespace-pre-line">{{ $slot }}</x-bubble>
        @foreach ($buttons as $button)
            <p dir="auto" data-preview-button class="bg-card border-line rounded-control text-brand text-small border px-4 py-2.5 text-center font-semibold wrap-anywhere">{{ $button }}</p>
        @endforeach
    </div>
</figure>
