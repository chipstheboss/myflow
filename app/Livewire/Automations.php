<?php

namespace App\Livewire;

use App\Automations\Draft;
use App\Automations\Readiness;
use App\Automations\Summary;
use App\Automations\Templates;
use App\Models\Automation;
use App\Models\AutomationRun;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.layout', ['nav' => true])]
class Automations extends Component
{
    #[Locked]
    public string $news = '';

    #[Locked]
    public bool $turnedOn = false;

    public function mount(): void
    {
        $this->news = (string) session('success');
        $this->turnedOn = $this->news !== '';
    }

    public function toggle(int $id)
    {
        $automation = Automation::findOrFail($id);
        $this->turnedOn = false;
        if ($automation->active) {
            $automation->update(['active' => false]);
            $this->news = __('automations.list.turned_off', ['name' => $automation->title()]);

            return null;
        }
        if (Readiness::problems($automation->currentDraft()) !== []) {
            return $this->redirectRoute('automations.edit', ['automation' => $id, 'verifier' => 1]);
        }
        $this->news = Templates::turnOn($automation);
        $this->turnedOn = true;
    }

    public function duplicate(int $id): void
    {
        $automation = Automation::findOrFail($id);
        $copy = Draft::create(__('automations.list.copy_name', ['name' => $automation->title()]), Draft::definition($automation->currentDraft()));
        $this->turnedOn = false;
        $this->news = __('automations.list.duplicated', ['name' => $copy->title()]);
    }

    public function delete(int $id): void
    {
        $automation = Automation::findOrFail($id);
        $this->turnedOn = false;
        $this->news = __('automations.list.deleted', ['name' => $automation->title()]);
        $automation->remove();
    }

    public function render()
    {
        $automations = Automation::with('version')->oldest('id')->get();

        return view('livewire.automations', [
            'automations' => $automations,
            // What runs, or what is being written if it never ran.
            'sentences' => $automations->mapWithKeys(fn (Automation $one) => [$one->id => Summary::sentence($one->active ? $one->version->definition : $one->currentDraft(), quotes: false)]),
            'orders' => AutomationRun::join('orders', 'orders.id', '=', 'automation_runs.order_id')->whereNotNull('orders.connection_id')
                ->groupBy('automation_id')->selectRaw('automation_id, count(distinct order_id) as total')->pluck('total', 'automation_id'),
        ])->title(__('pages.automations.title'));
    }
}
