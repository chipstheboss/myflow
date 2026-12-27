<?php

namespace App\Livewire;

use App\Automations\Draft;
use App\Automations\Templates;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** The ready-made automations first, because almost everyone needs one of them. */
#[Layout('components.layout', ['nav' => true])]
class NewAutomation extends Component
{
    public function choose(string $template)
    {
        abort_unless(in_array($template, Templates::LIBRARY, true), 404);

        return $this->edit(__("automations.$template.name"), Templates::definition($template));
    }

    public function fromZero()
    {
        return $this->edit(__('automations.new.zero_name'), Draft::EMPTY);
    }

    /** @param array<string, mixed> $definition */
    private function edit(string $name, array $definition)
    {
        return $this->redirectRoute('automations.edit', Draft::create($name, $definition)->id);
    }

    public function render()
    {
        return view('livewire.new-automation', ['templates' => Templates::LIBRARY])->title(__('automations.new.title'));
    }
}
