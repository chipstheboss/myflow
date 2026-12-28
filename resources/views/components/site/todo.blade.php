{{-- Something the owner must supply. Always visible, so that it is never published by mistake. --}}
@props(['name'])
<span data-todo-site {{ $attributes->class('border-wait bg-wait-pale text-wait text-small rounded-control inline-block border border-dashed px-2 py-0.5 font-medium') }}>[PLACEHOLDER : {{ __("site.todo.$name") }}]</span>
