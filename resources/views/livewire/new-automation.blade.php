<div class="gap-section flex flex-col">
    <x-heading :title="__('automations.new.title')" :intro="__('automations.new.intro')" />
    <ul class="flex flex-col gap-3">
        @foreach ($templates as $template)
            <li>
                <button type="button" wire:click="choose('{{ $template }}')" class="bg-card border-line rounded-card p-card hover:border-brand flex w-full cursor-pointer items-start gap-4 border text-left data-loading:pointer-events-none data-loading:opacity-60">
                    <span class="bg-brand-pale text-brand flex size-11 shrink-0 items-center justify-center rounded-full"><x-icon :name="__('automations.new.icons')[$template]" /></span>
                    <span class="min-w-0"><span class="text-lead block font-semibold">{{ __("automations.$template.name") }}</span><span class="text-soft mt-1 block">{{ __("automations.$template.text") }}</span></span>
                </button>
            </li>
        @endforeach
    </ul>
    <div class="text-center">
        <p class="text-soft text-small">{{ __('automations.new.zero_text') }}</p>
        <x-button variant="quiet" wire:click="fromZero">{{ __('automations.new.zero') }}</x-button>
    </div>
</div>
