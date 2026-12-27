<x-layout :title="__('ui.page_error.'.$code.'.0')">
    <div class="flex flex-1 flex-col justify-center">
        <x-empty level="1" icon="alert" :title="__('ui.page_error.'.$code.'.0')" :text="__('ui.page_error.'.$code.'.1')">
            <x-button :href="url('/')">{{ __('ui.back_home') }}</x-button>
        </x-empty>
    </div>
</x-layout>
