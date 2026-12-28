{{-- Where a client stands. The reason may be long, so it wraps inside the badge. --}}
@props(['status'])
<x-badge :tone="$status->tone" :icon="$status->icon" class="max-w-full rounded-control! whitespace-normal! text-left" data-client-status="{{ $status->key }}">{{ $status->label() }}</x-badge>
