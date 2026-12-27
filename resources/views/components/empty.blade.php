{{-- One sentence for the benefit, one button to start. --}}
@props(['title', 'text', 'icon', 'level' => 2])
<section class="bg-card border-line rounded-card flex flex-col items-center border px-6 py-10 text-center">
    {{-- A road that has not been travelled yet, with its first stop. --}}
    <div aria-hidden="true" class="mb-5 flex w-full max-w-60 items-center">
        <span class="border-edge flex-1 border-t-2 border-dotted"></span>
        <span class="bg-sun text-ink ring-sun-pale mx-3 flex size-14 items-center justify-center rounded-full ring-8"><x-icon :name="$icon" class="size-7" /></span>
        <span class="border-edge flex-1 border-t-2 border-dotted"></span>
    </div>
    <h{{ $level }} class="text-lead font-semibold">{{ $title }}</h{{ $level }}>
    <p class="text-soft mt-2 mb-6 max-w-sm text-pretty">{{ $text }}</p>
    {{ $slot }}
</section>
