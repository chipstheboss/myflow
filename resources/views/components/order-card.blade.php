{{-- One order in a list or on the board: who, what, where, how much, its status and since when. --}}
@props(['order', 'level' => 2, 'compact' => false])
<article {{ $attributes->class(['bg-card border-line rounded-card shadow-card flex flex-col border pt-1 pb-2', 'px-4' => ! $compact, 'px-4 xl:px-3' => $compact]) }}>
    <h{{ $level }} class="font-semibold"><a href="{{ route('orders.show', $order->id) }}" class="text-brand min-h-touch inline-flex min-w-12 items-center underline-offset-4 wrap-anywhere hover:underline">{{ $order->customer_name }}</a></h{{ $level }}>
    <p class="text-soft text-small -mt-1 wrap-anywhere">{{ $order->number }} @if ($order->is_test)<x-test-mark />@endif</p>
    <p class="mt-2 wrap-anywhere">{{ App\Support\Text::products($order->items ?? []) ?: __('tracking.no_product') }}</p>
    <p class="text-soft text-small wrap-anywhere">{{ $order->city }}</p>
    <div class="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <x-status :status="$order->status" @class(['xl:whitespace-normal! xl:px-2!' => $compact]) />
        <span class="font-semibold whitespace-nowrap">{{ $order->price() }}</span>
    </div>
    <div class="border-line mt-2 flex flex-wrap items-center justify-between gap-x-3 border-t pt-1">
        <x-phone-link :order="$order" />
        <span class="text-soft text-small">{{ App\Support\Text::ago($order->lastActionAt()) }}</span>
    </div>
    {{ $slot }}
</article>
