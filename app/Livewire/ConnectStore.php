<?php

namespace App\Livewire;

use App\Enums\ConnectionState;
use App\Enums\StoreFeature;
use App\Enums\StoreMode;
use App\Jobs\ImportRecentOrders;
use App\Jobs\PlaceTestOrder;
use App\Models\Connection;
use App\Models\Seller;
use App\Models\StoreRequest;
use App\Services\StoreOutbox;
use App\Stores\Stores;
use App\Support\PublicAddress;
use App\Support\Text;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Choose how the orders arrive, then manage that store. Step 2 of the guided setup, and a page of the settings. */
#[Layout('components.layout', ['nav' => true])]
class ConnectStore extends Component
{
    #[Locked]
    public bool $setup = false;

    /** Empty while the seller is choosing. */
    #[Locked]
    public ?int $storeId = null;

    /** Shown once, right after it is created. Reloading or leaving the page hides it for good. */
    #[Locked]
    public string $newKey = '';

    #[Locked]
    public string $news = '';

    public string $name = '';

    /** Where the store receives our statuses, emptied as soon as it is read. */
    public string $address = '';

    public bool $missing = false;

    public string $wanted = '';

    #[Locked]
    public string $requested = '';

    /** @param ?bool $setup null when the page is opened from its address */
    public function mount(?bool $setup = null, ?int $store = null): void
    {
        $this->setup = (bool) $setup;
        if ($setup) {
            $this->storeId = Connection::mainStore()?->id;
        } elseif ($store !== null) {
            $this->storeId = $store;
            $this->name = $this->store()->name();
        }
    }

    public function choose(string $type)
    {
        abort_unless(in_array($type, Stores::codes(), true), 404);
        // Pressed twice, it adds one store.
        if ($this->storeId !== null) {
            return null;
        }
        $key = Str::random(40);
        $connection = Connection::addStore($type, $key, replace: $this->setup);
        $this->reset('missing', 'requested', 'wanted');
        $this->storeId = $connection->id;
        $this->name = $connection->name();
        $this->newKey = $this->sends($connection) && ! $connection->simulated ? $key : '';

        // Nothing to prepare: the orders are added later.
        return $this->setup && $connection->verified_at !== null ? $this->goOn($connection) : null;
    }

    public function backToList(): void
    {
        abort_unless($this->setup, 404);
        $this->reset('storeId', 'newKey', 'news');
    }

    public function renewKey(): void
    {
        $connection = $this->store();
        abort_unless($this->sends($connection) && ! $connection->simulated, 404);
        $this->newKey = Str::random(40);
        $connection->reconnect($this->newKey);
    }

    public function check()
    {
        $connection = $this->store();
        abort_unless($this->sends($connection), 404);
        $connection->startCheck();
        if ($connection->store()->supports(StoreFeature::TestOrder)) {
            PlaceTestOrder::dispatch($connection->seller_id, $connection->id);
            $this->news = $this->setup ? '' : __('stores.test_sent');
        }

        return $this->waitForOrder();
    }

    /** Called every few seconds while waiting. In the setup, good news opens the next step. */
    public function waitForOrder()
    {
        $connection = $this->store();
        $connection->giveUpCheck();
        $connection->refresh();

        return $this->setup && $connection->state() === ConnectionState::Connected ? $this->goOn($connection) : null;
    }

    private function goOn(Connection $connection)
    {
        session()->flash('success', __('stores.connected', ['name' => $connection->name()]));
        session()->flash('note', __('stores.connected_note.'.match (true) {
            $connection->simulated => 'simulated',
            default => $connection->store()->mode()->name,
        }));

        return $this->leave();
    }

    /** To the next step, or back to the furthest one if the seller only came to connect a store. */
    public function leave()
    {
        abort_unless($this->setup, 404);
        /** @var Seller $seller */
        $seller = Auth::user();
        $seller->reachStep(3);

        return $this->redirectRoute('setup');
    }

    public function saveName(): void
    {
        $connection = $this->store();
        $this->name = trim($this->name);
        $this->validate(['name' => ['required', 'string', 'max:50']]);
        $this->name = Connection::freeName($this->name, $connection->id);
        $connection->update(['name' => $this->name]);
        $this->news = __('stores.name_saved');
    }

    /** Empty, it stops the statuses. */
    public function saveAddress(PublicAddress $addresses, StoreOutbox $outbox): void
    {
        $connection = $this->store();
        abort_unless(in_array('status_address', $connection->store()->fields(), true), 404);
        $address = trim($this->address);
        $this->validate(['address' => ['nullable', 'string', 'max:500', function ($attribute, $value, $fail) use ($address, $addresses) {
            $address === '' || $addresses->accepts($address) || $fail(__('stores.status_address.wrong'));
        }]]);
        $this->address = '';
        $connection->giveAccess('status_address', $address);
        $outbox->sendAgain($connection);
        $this->news = __($address === '' ? 'stores.status_address.removed' : 'stores.status_address.saved');
    }

    public function import(bool $start): void
    {
        $connection = $this->store();
        abort_unless($connection->store()->supports(StoreFeature::Import), 404);
        ImportRecentOrders::dispatch($connection->seller_id, $connection->id, $start);
        $this->news = __('stores.import.started');
    }

    public function disconnect()
    {
        abort_if($this->setup, 404);
        $connection = $this->store();
        $connection->disconnect();
        session()->flash('success', __('stores.disconnect.done', ['name' => $connection->name()]));
        session()->flash('note', __('stores.disconnect.kept'));

        return $this->redirectRoute('settings.connections');
    }

    public function askForAnother(): void
    {
        $this->missing = true;
        $this->requested = '';
    }

    public function request(): void
    {
        $this->wanted = trim($this->wanted);
        $this->validate(['wanted' => ['required', 'string', 'max:60']]);
        StoreRequest::createOrFirst(['name_key' => mb_substr(Text::cityKey($this->wanted), 0, 60)], ['name' => $this->wanted]);
        $this->requested = $this->wanted;
        $this->reset('missing', 'wanted');
    }

    public function render(Stores $stores)
    {
        $connection = $this->storeId === null ? null : $this->store();
        $type = $connection?->store();

        return view('livewire.connect-store', [
            'types' => $stores->all(),
            'connection' => $connection,
            'type' => $type,
            'mode' => $type?->mode()->name,
            'connected' => $connection?->state() === ConnectionState::Connected,
            'canImport' => $type?->supports(StoreFeature::Import) ?? false,
            'canTest' => $type?->supports(StoreFeature::TestOrder) ?? false,
        ])->title($connection?->name() ?? __('stores.choose.title'));
    }

    /** Disconnected, it has nothing left to manage. */
    private function store(): Connection
    {
        return Connection::stores()->first(fn (Connection $store) => $store->id === $this->storeId && $store->hasAccess()) ?? abort(404);
    }

    private function sends(Connection $connection): bool
    {
        return $connection->store()->mode() === StoreMode::Sends;
    }
}
