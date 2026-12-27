<?php

namespace App\Livewire;

use App\Automations\Engine;
use App\Models\CityRule;
use App\Models\Connection;
use App\Models\Seller;
use App\Support\Text;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Which connected company takes the parcels. */
#[Layout('components.layout', ['nav' => true])]
class CourierChoice extends Component
{
    public string $usual = '';

    public string $city = '';

    public string $cityCompany = '';

    public string $saved = '';

    public function mount(): void
    {
        $this->usual = (string) $this->seller()->courier;
    }

    public function saveUsual(Engine $engine): void
    {
        $this->validate(['usual' => ['required', Rule::in(array_keys(Connection::usableCouriers()))]]);
        $this->seller()->update(['courier' => $this->usual]);
        $this->saved = 'usual';
        $engine->resumeBlocked();
    }

    public function addCity(Engine $engine): void
    {
        $this->validate([
            'city' => ['required', 'string', 'max:100'],
            'cityCompany' => ['required', Rule::in(array_keys(Connection::usableCouriers()))],
        ]);
        CityRule::updateOrCreate(['city_key' => Text::cityKey($this->city)], ['city' => trim($this->city), 'company' => $this->cityCompany]);
        $this->reset('city', 'cityCompany');
        $this->saved = 'city';
        $engine->resumeBlocked();
    }

    public function removeCity(int $rule): void
    {
        CityRule::findOrFail($rule)->delete();
        $this->saved = '';
    }

    public function render()
    {
        return view('livewire.courier-choice', [
            'couriers' => Connection::usableCouriers(),
            'rules' => CityRule::orderBy('city')->get(),
        ])->title(__('couriers.choice.title'));
    }

    private function seller(): Seller
    {
        return Auth::user();
    }
}
