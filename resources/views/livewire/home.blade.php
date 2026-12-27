<div class="flex flex-col gap-5 pt-2">
    <h1>{{ __('home.hello', ['name' => $seller->name]) }}</h1>

    @if (session('success'))
        <p role="status" class="bg-ok-pale text-ok rounded-2xl p-4 font-semibold">✓ {{ session('success') }}</p>
    @endif

    @unless ($seller->setup_completed_at)
        <section class="bg-brand rounded-2xl p-5 text-white">
            <h2>{{ __('home.resume_heading') }}</h2>
            <p class="mt-1">{{ __('home.resume_text', ['step' => $seller->setup_step, 'total' => $seller::LAST_STEP, 'name' => __("setup.steps.{$seller->setup_step}")]) }}</p>
            <a class="btn bg-sun text-ink mt-4" href="{{ route('setup') }}">{{ __('home.resume') }}</a>
        </section>
    @endunless

    <section class="card">
        <h2>{{ __('home.connections') }}</h2>
        @foreach ([[2, 'ellectroma', $store, 'connections.state'], [3, 'ozon_express', $courier, 'connections.state_courier']] as [$step, $kind, $connection, $words])
            <div class="border-line mt-3 flex flex-wrap items-start justify-between gap-2 border-t pt-3">
                <div>
                    <p class="mb-2 font-medium">{{ __("connections.$kind") }}</p>
                    <x-state :connection="$connection" :words="$words" />
                </div>
                @if ($seller->setup_step >= $step)
                    <a class="btn-link" href="{{ route('setup', $step) }}" aria-label="{{ __('home.manage') }} {{ __("connections.$kind") }}">{{ __('home.manage') }}</a>
                @endif
            </div>
        @endforeach
    </section>

    <section class="card">
        <h2>{{ __('home.automation') }}</h2>
        @if ($automation)
            <p class="mt-2 font-medium">{{ __("automations.{$automation->template}.name") }} <span class="bg-ok-pale text-ok ml-1 rounded-full px-3 py-1 text-sm font-semibold">✓ {{ __('home.active') }}</span></p>
            <p class="text-soft mt-2 text-sm">{{ __('home.simulated') }}</p>
        @else
            <p class="text-soft mt-2">{{ __('home.inactive') }}</p>
        @endif
    </section>

    <section class="card">
        <h2>{{ __('home.orders') }}</h2>
        @forelse ($orders as $order)
            <div class="border-line mt-3 flex justify-between gap-3 border-t pt-3">
                <div class="min-w-0">
                    <p class="truncate font-medium">{{ $order->number }}</p>
                    <p class="text-soft text-sm">{{ $order->customer_name }}, {{ $order->city }}</p>
                </div>
                <div class="shrink-0 text-right">
                    <p class="font-medium">{{ __('orders.amount', ['total' => $order->amount()]) }}</p>
                    <p class="text-sm">{{ $order->status->label() }}</p>
                </div>
            </div>
        @empty
            <p class="text-soft mt-2">{{ __('home.no_orders') }}</p>
        @endforelse
    </section>
</div>
