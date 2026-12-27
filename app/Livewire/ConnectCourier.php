<?php

namespace App\Livewire;

use App\Automations\Engine;
use App\Couriers\Connector;
use App\Couriers\Courier;
use App\Couriers\Couriers;
use App\Enums\ConnectionKind;
use App\Enums\ConnectionState;
use App\Enums\CourierFeature;
use App\Jobs\CheckCourier;
use App\Models\Connection;
use App\Models\CourierRequest;
use App\Models\Seller;
use App\Support\Text;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Choose a delivery company, give its access details, replace or remove them. Step 3 of the guided setup, and a page of the settings. */
#[Layout('components.layout', ['nav' => true])]
class ConnectCourier extends Component
{
    #[Locked]
    public bool $setup = false;

    /** Empty while the seller is choosing. */
    #[Url(as: 'livreur')]
    public string $company = '';

    public string $search = '';

    /** @var array<string, string> what the seller types, emptied as soon as it is read */
    public array $access = [];

    /** The form of a connected company opens only when asked. */
    public bool $replacing = false;

    public bool $missing = false;

    public string $wanted = '';

    #[Locked]
    public string $requested = '';

    public function mount(bool $setup = false): void
    {
        $this->setup = $setup;
        if ($this->courier() === null) {
            $this->company = $setup ? (string) (Connection::usableCouriers()[(string) $this->seller()->courier]->company ?? '') : '';
        }
        $this->emptyAccess();
    }

    public function choose(string $company): void
    {
        $this->company = $company;
        abort_if($this->courier() === null, 404);
        $this->startAgain();
    }

    public function backToList(): void
    {
        $this->company = '';
        $this->startAgain();
    }

    private function startAgain(): void
    {
        $this->reset('replacing', 'missing', 'search');
        $this->emptyAccess();
        $this->resetValidation();
    }

    /** Every field gets an empty text: the browser keeps what was typed in a field that merely disappears from the list. */
    private function emptyAccess(): void
    {
        $this->access = array_fill_keys(Connector::FIELDS, '');
    }

    public function check()
    {
        $courier = $this->courier() ?? abort(404);
        $saved = Connection::courier($this->company)->credentials ?? [];
        $typed = array_map(fn ($value) => is_string($value) ? trim($value) : '', $this->access);
        $this->access = $typed;
        $this->validate(collect($courier->fields())->mapWithKeys(fn ($field) => [
            "access.$field" => [isset($saved[$field]) ? 'nullable' : 'required', 'string', 'max:255'],
        ])->all());
        // Emptied now, so the page never receives it back.
        $this->emptyAccess();
        $this->replacing = false;

        $connection = Connection::updateOrCreate(['kind' => ConnectionKind::Courier, 'company' => $this->company], [
            'credentials' => collect($courier->fields())->mapWithKeys(fn ($field) => [$field => ($typed[$field] ?? '') ?: $saved[$field]])->all(),
            'verified_at' => null, 'problem' => null, 'check_started_at' => now(),
        ]);
        CheckCourier::dispatch($connection->seller_id, $connection->id, true);

        return $this->waitForCheck();
    }

    /** Called every second while checking. In the setup, good news with nothing to read opens the next step. */
    public function waitForCheck()
    {
        $connection = Connection::courier($this->company);
        if ($connection?->check_started_at?->lt(now()->subMinute())) {
            $connection->failed('unavailable');
        }
        if ($this->setup && $connection?->state() === ConnectionState::Connected && $this->newsAddress($connection) === null) {
            session()->flash('success', __('setup.courier.connected', ['name' => $connection->name()]));
            session()->flash('note', $connection->simulated ? __('setup.courier.simulated') : null);

            return $this->leave();
        }

        return null;
    }

    /** To the next step, or back to the furthest one if the seller only came to connect a company. */
    public function leave()
    {
        abort_unless($this->setup, 404);
        $this->seller()->reachStep(4);

        return $this->redirectRoute('setup');
    }

    public function request(): void
    {
        $this->wanted = trim($this->wanted);
        $this->validate(['wanted' => ['required', 'string', 'max:60']]);
        CourierRequest::createOrFirst(['name_key' => mb_substr(Text::cityKey($this->wanted), 0, 60)], ['name' => $this->wanted]);
        $this->requested = $this->wanted;
        $this->reset('missing', 'wanted', 'search');
    }

    public function askForAnother(): void
    {
        $this->missing = true;
        $this->wanted = mb_substr($this->search, 0, 60);
        $this->requested = '';
    }

    public function makeUsual(Engine $engine): void
    {
        abort_unless(isset(Connection::usableCouriers()[$this->company]), 404);
        $this->seller()->update(['courier' => $this->company]);
        $engine->resumeBlocked();
    }

    public function disconnect()
    {
        $connection = Connection::courier($this->company) ?? abort(404);
        $connection->disconnect();
        $choose = $this->seller()->fresh()->courier === null && Connection::usableCouriers() !== [];
        session()->flash('success', __('couriers.disconnect.done', ['name' => $connection->name()]));
        session()->flash('note', __($choose ? 'couriers.disconnect.choose' : 'couriers.disconnect.kept'));

        return $this->redirectRoute($choose ? 'settings.couriers' : 'settings');
    }

    public function render(Couriers $couriers)
    {
        $courier = $this->courier();
        $connections = Connection::where('kind', ConnectionKind::Courier)->get()->filter->hasAccess()->keyBy('company');
        $connection = $connections[$this->company] ?? null;
        $search = Text::plain($this->search);

        return view('livewire.connect-courier', [
            'courier' => $courier,
            'connection' => $connection,
            'connected' => $connection?->state() === ConnectionState::Connected,
            'usual' => $connection !== null && $this->seller()->courier === $this->company,
            'newsAddress' => $connection === null ? null : $this->newsAddress($connection),
            'connections' => $connections,
            'couriers' => array_filter($couriers->all(), fn (Courier $one) => $search === '' || str_contains(Text::plain($one->name()), $search)),
        ])->title($courier?->name() ?? __('couriers.connect.title'));
    }

    /** The address to give to a real company that sends its news. A simulated one already knows it. */
    private function newsAddress(Connection $connection): ?string
    {
        $courier = app(Couriers::class)->find($connection->company);

        return $courier?->supports(CourierFeature::Updates) && ! $courier->isSimulated() ? route('courier.news', $connection->public_id) : null;
    }

    private function courier(): ?Courier
    {
        return in_array($this->company, Couriers::codes(), true) ? app(Couriers::class)->find($this->company) : null;
    }

    private function seller(): Seller
    {
        return Auth::user();
    }
}
