<div class="flex flex-1 flex-col gap-6">
    <nav aria-label="{{ __('setup.title') }}">
        <p class="text-soft mb-2 text-sm font-medium">{{ __('setup.progress', ['step' => $step, 'total' => 5]) }}</p>
        {{-- Drawn like a parcel's route: the seller can go back to any step already reached. --}}
        <ol class="flex items-center">
            @foreach (__('setup.steps') as $number => $name)
                <li @class(['flex items-center', 'flex-1' => ! $loop->last])>
                    @php($dot = 'flex size-11 items-center justify-center rounded-full border-2 font-semibold')
                    @if ($number <= $reached)
                        <a href="{{ route('setup', $number) }}" aria-label="{{ $number }}. {{ $name }}" @if ($number === $step) aria-current="step" @endif
                            @class([$dot, 'bg-brand border-brand text-white' => $number === $step, 'bg-brand-pale border-brand text-brand' => $number !== $step])>{{ in_array($number, $done, true) && $number !== $step ? '✓' : $number }}</a>
                    @else
                        <span aria-label="{{ $number }}. {{ $name }}" class="{{ $dot }} border-line bg-card text-soft">{{ $number }}</span>
                    @endif
                    @unless ($loop->last)
                        <span aria-hidden="true" @class(['h-0.5 flex-1', 'bg-brand' => $number < $reached, 'bg-line' => $number >= $reached])></span>
                    @endunless
                </li>
            @endforeach
        </ol>
    </nav>

    @include('livewire.setup.'.['', 'shop', 'store', 'courier', 'automation', 'test'][$step])

    <p class="text-soft mt-auto text-sm">{{ __('setup.saved') }}</p>
</div>
