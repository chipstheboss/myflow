{{-- The parcel's route, from top to bottom. Fill it with x-journey.stop. --}}
<ol {{ $attributes->merge(['aria-label' => __('ui.journey.label')]) }}>{{ $slot }}</ol>
