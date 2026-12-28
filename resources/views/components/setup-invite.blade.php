{{-- Start the setup, or go on with it. --}}
@props(['seller', 'choose' => false])
@unless ($seller->setup_completed_at)
    @php($start = $seller->setup_step === 1 ? 'start' : 'resume')
    <x-card :title="__('pages.home.'.$start.'_title')">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <p class="text-soft max-w-prose">{{ __('pages.home.'.$start.'_text', ['step' => $seller->setup_step, 'total' => $seller::LAST_STEP, 'name' => __("setup.steps.{$seller->setup_step}")]) }} @if ($choose && $start === 'start'){{ __('pages.home.start_choose') }}@endif</p>
            <x-button :href="route('setup')">{{ __('pages.home.'.$start) }}</x-button>
        </div>
    </x-card>
@endunless
