@props(['order'])
<li class="border-line flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t py-4 first:border-t-0 first:pt-0 last:pb-0">
    <div class="min-w-0">
        <p class="font-semibold">@if ($order->connection_id)<a href="{{ route('orders.show', $order->id) }}" class="text-brand min-h-touch inline-flex min-w-12 items-center underline underline-offset-4 wrap-anywhere">{{ $order->number }}</a>@else{{ $order->number }}@endif @if ($order->is_test)<x-test-mark />@endif</p>
        <p class="text-soft text-small">{{ $order->customer_name }}, {{ $order->city }}</p>
    </div>
    <div class="flex items-center gap-3">
        <span class="font-medium whitespace-nowrap">{{ __('orders.amount', ['total' => $order->amount()]) }}</span>
        <x-status :status="$order->status" />
    </div>
</li>
