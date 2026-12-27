<x-layout nav :title="__('pages.messages.title')">
    <x-heading :title="__('pages.messages.title')" :intro="__('pages.messages.intro')" />
    @if ($messages->isNotEmpty())
        <x-card>
            <p class="text-soft text-small mb-5">{{ __('pages.messages.simulated') }}</p>
            <ul class="flex flex-col gap-5">
                @foreach ($messages as $message)
                    <li>
                        <p class="text-small mb-1.5 font-medium">{{ __('pages.messages.about', ['name' => $message->order->customer_name, 'number' => $message->order->number]) }} @if ($message->simulated)<x-test-mark />@endif</p>
                        <x-bubble>{{ $message->text }}</x-bubble>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @else
        <x-empty icon="message" :title="__('pages.messages.empty_title')" :text="__('pages.messages.empty_text')">
            <x-button :href="route('setup', 5)">{{ __('pages.messages.empty_button') }}</x-button>
        </x-empty>
    @endif
</x-layout>
