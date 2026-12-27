{{-- A text of several lines. "words" are buttons that add a word where the cursor is. The slot is shown right under it. --}}
@props(['label', 'name', 'words' => [], 'wordsLabel' => null])
<div class="min-w-0">
    <label for="{{ $name }}" class="mb-2 block font-medium">{{ $label }}</label>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="5" dir="auto" {{ $attributes->class('rounded-control bg-card text-body border-edge block w-full border px-4 py-3') }}></textarea>
    {{ $slot }}
    @if ($words !== [])
        <div role="group" aria-label="{{ $wordsLabel }}" class="mt-3">
            <p class="text-soft text-small mb-2">{{ $wordsLabel }}</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($words as $word)
                    <button type="button" data-word="{{ $word }}" data-into="{{ $name }}" class="min-h-touch rounded-control border-line bg-card text-brand text-small hover:bg-brand-pale cursor-pointer border px-3 font-semibold">{{ trim($word, '[]') }}</button>
                @endforeach
            </div>
        </div>
    @endif
</div>
