@props(['items'])
<ul {{ $attributes->class('flex flex-col gap-3') }}>
    @foreach ($items as $item)<li class="flex gap-2.5"><x-icon name="check" class="text-teal mt-0.5 size-5" />{{ $item }}</li>@endforeach
</ul>
