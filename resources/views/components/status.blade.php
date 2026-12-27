@props(['status'])
<x-badge :tone="$status->tone()" :icon="$status->icon()" data-status="{{ $status->value }}" {{ $attributes }}>{{ $status->label() }}</x-badge>
