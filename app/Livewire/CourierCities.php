<?php

namespace App\Livewire;

use App\Automations\Engine;
use App\Models\Connection;
use App\Models\CourierCity;
use App\Support\Text;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** The cities that a company writes differently. The seller chooses once, and the waiting orders continue. */
#[Layout('components.layout', ['nav' => true])]
class CourierCities extends Component
{
    /** @var array<int, string> */
    public array $choice = [];

    public string $saved = '';

    public string $next = '';

    public function mount(): void
    {
        $this->choice = CourierCity::pluck('courier_city_id', 'id')->map(fn ($id) => (string) $id)->all();
    }

    public function save(int $id, Engine $engine): void
    {
        $city = CourierCity::findOrFail($id);
        $connection = Connection::courier($city->company);
        $known = $connection->cities ?? [];
        $this->validate(["choice.$id" => ['required', 'string', Rule::in(array_column($known, 'id'))]]);
        $city->update(['courier_city_id' => $this->choice[$id]]);
        $this->saved = __('couriers.cities.saved', ['city' => $city->city]);
        $this->next = $connection->usable() ? __('couriers.cities.continues') : __('couriers.cities.waits', ['company' => $connection->name()]);
        $engine->resumeBlocked();
    }

    public function render()
    {
        $couriers = Connection::couriersWithCities();
        $cities = CourierCity::whereIn('company', array_keys($couriers))->orderBy('city')->get();

        return view('livewire.courier-cities', [
            'couriers' => $couriers,
            'toRecognise' => $cities->whereNull('courier_city_id'),
            'recognised' => $cities->whereNotNull('courier_city_id'),
            'options' => $cities->mapWithKeys(fn (CourierCity $city) => [$city->id => $this->closestFirst($city, $couriers[$city->company]->cities ?? [])]),
        ])->title(__('couriers.cities.title'));
    }

    /**
     * The most similar names come first, but the seller always chooses.
     *
     * @param  list<array{id: string, name: string}>  $known
     * @return array<string, string>
     */
    private function closestFirst(CourierCity $city, array $known): array
    {
        return collect($known)->sortBy(fn ($one) => [-(int) (similar_text(Text::plain($one['name']), $city->city_key, $percent) > 0 && $percent >= 50) * $percent, $one['name']])
            ->mapWithKeys(fn ($one) => [$one['id'] => $one['name']])->all();
    }
}
