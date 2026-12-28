@props(['order'])
<li class="border-line flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t py-3 first:border-t-0 first:pt-0 last:pb-0">
    <div class="min-w-0">
        <p class="font-semibold">@if ($order->connection_id)<a href="{{ route('orders.show', $order->id) }}" class="text-brand min-h-touch inline-flex min-w-12 items-center underline-offset-4 wrap-anywhere hover:underline">{{ $order->customer_name }}</a>@else{{ $order->customer_name }}@endif @if ($order->is_test)<x-test-mark />@endif</p>
        <p class="text-soft text-small wrap-anywhere">{{ $order->number }}, {{ $order->city }}, {{ App\Support\Text::ago($order->lastActionAt()) }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-3">
        <span class="font-medium whitespace-nowrap">{{ $order->price() }}</span>
        <x-status :status="$order->status" />
    </div>
</li>
