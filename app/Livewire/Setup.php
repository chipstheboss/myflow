<?php

namespace App\Livewire;

use App\Automations\Engine;
use App\Automations\Templates;
use App\Enums\ConnectionKind;
use App\Enums\ConnectionState;
use App\Enums\OrderStatus;
use App\Models\Automation;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Seller;
use App\Services\OrderFlow;
use App\Stores\SimulatedStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.layout')]
class Setup extends Component
{
    #[Locked]
    public int $step = 1;

    public string $shopName = '';

    public string $shopCity = '';

    public string $shopPhone = '';

    /** Shown once, right after it is created. Reloading or leaving the page hides it for good. */
    #[Locked]
    public string $newKey = '';

    public string $template = 'confirm_ship';

    public function mount(?int $step = null)
    {
        $seller = $this->seller();
        $this->step = $step ?? $seller->setup_step;

        if ($this->step < 1 || $this->step > $seller->setup_step) {
            return $this->redirectRoute('setup', ['step' => $seller->setup_step]);
        }

        // Deleted since
        if ($this->step === 5 && $this->automation() === null) {
            return $this->redirectRoute('setup', ['step' => 4]);
        }

        $this->shopName = (string) $seller->shop_name;
        $this->shopCity = (string) $seller->shop_city;
        $this->shopPhone = (string) $seller->shop_phone;
        $this->template = $this->automation()->template ?? 'confirm_ship';
        if ($this->step === 2) {
            $this->firstStoreKey();
        }
    }

    public function saveShop()
    {
        $this->shopPhone = preg_replace('/[\s.\-]/', '', $this->shopPhone);
        $data = $this->validate([
            'shopName' => ['required', 'string', 'max:100'],
            'shopCity' => ['required', 'string', 'max:100'],
            'shopPhone' => ['required', 'regex:/^(\+212|00212|0)[5-8]\d{8}$/D'],
        ]);

        $this->seller()->update([
            'shop_name' => $data['shopName'],
            'shop_city' => $data['shopCity'],
            'shop_phone' => '+212'.substr($data['shopPhone'], -9),
        ]);

        return $this->goOn(2);
    }

    /** Ready when the seller arrives. Only the visit that creates the key can show it. */
    private function firstStoreKey(): void
    {
        $key = Str::random(40);
        $store = Connection::ofKind(ConnectionKind::Ellectroma) ?? Connection::createOrFirst(['kind' => ConnectionKind::Ellectroma], ['credentials' => ['key' => $key]]);
        $this->newKey = $store->wasRecentlyCreated ? $key : '';
    }

    public function createStoreKey(): void
    {
        $this->newKey = Str::random(40);
        Connection::updateOrCreate(['kind' => ConnectionKind::Ellectroma], [
            'credentials' => ['key' => $this->newKey],
            'verified_at' => null,
            'problem' => null,
            'check_started_at' => null,
        ]);
    }

    public function checkStore(): void
    {
        Connection::ofKind(ConnectionKind::Ellectroma)?->startCheck();
    }

    /** Called every few seconds while waiting. */
    public function waitForStore(): void
    {
        Connection::ofKind(ConnectionKind::Ellectroma)?->giveUpCheck();
    }

    public function leaveStore()
    {
        return $this->goOn(3);
    }

    public function saveAutomation(OrderFlow $flow, SimulatedStore $store)
    {
        $this->validate(['template' => ['required', Rule::in(Templates::SETUP)]]);

        if ($this->automation()?->template !== $this->template) {
            DB::transaction(function () {
                Automation::whereNotNull('chosen_at')->update(['chosen_at' => null]);
                // Another card must be tested again. The one already on keeps working until then.
                Templates::for($this->template)->update(['chosen_at' => now(), 'test_order_id' => null]);
            });
        }

        // The test starts at once: nothing else can be done on the next step.
        if ($this->automation()->test_order_id === null) {
            $this->startTest($flow, $store);
        }

        return $this->goOn(5);
    }

    public function startTest(OrderFlow $flow, SimulatedStore $store): void
    {
        $automation = $this->automation();
        if ($automation === null) {
            return;
        }

        DB::transaction(function () use ($automation, $flow, $store) {
            $order = $flow->startTest($store->readOrder(), $automation->version);
            $automation->update(['test_order_id' => $order->id]);
        });
    }

    public function reply(bool $yes, OrderFlow $flow): void
    {
        if ($order = $this->automation()?->testOrder) {
            $flow->customerReplied($order, $yes);
        }
    }

    public function noReply(Engine $engine): void
    {
        if ($order = $this->automation()?->testOrder) {
            $engine->skipWaits($order, all: true);
        }
    }

    public function activate()
    {
        $automation = $this->automation();
        if (! $this->testFinished($automation) || $this->courierMissing($automation)) {
            return null;
        }

        Templates::activate($automation);
        $this->seller()->update(['setup_completed_at' => $this->seller()->setup_completed_at ?? now()]);

        return $this->redirectRoute('setup', ['step' => 5]);
    }

    public function render()
    {
        $automation = $this->automation();
        $order = $this->step === 5 ? $automation?->testOrder?->load('steps') : null;

        $store = $this->connection(ConnectionKind::Ellectroma);
        $usable = Connection::usableCouriers();
        $finished = $this->testFinished($automation);

        return view('livewire.setup', [
            'reached' => $this->seller()->setup_step,
            // A skipped step keeps its number instead of a tick.
            'done' => array_keys(array_filter([
                1 => $this->seller()->shop_name !== null,
                2 => $store?->state() === ConnectionState::Connected,
                3 => $usable !== [],
                4 => $automation !== null,
                5 => (bool) $automation?->active,
            ])),
            'store' => $store,
            'courier' => $usable[(string) $this->seller()->courier] ?? null,
            'courierReady' => Connection::courierReady(),
            'automation' => $automation,
            'order' => $order,
            'finished' => $finished,
            'success' => $finished && $automation->active,
            'courierMissing' => $this->courierMissing($automation),
            'lastOrder' => $this->step === 2 ? Order::whereNotNull('connection_id')->latest('id')->first() : null,
        ])->title(__('setup.title'));
    }

    private function goOn(int $step)
    {
        $this->seller()->reachStep($step);

        return $this->redirectRoute('setup', ['step' => $step]);
    }

    private function seller(): Seller
    {
        return Auth::user();
    }

    private function connection(ConnectionKind $kind): ?Connection
    {
        return Connection::ofKind($kind);
    }

    private function automation(): ?Automation
    {
        return Automation::with(['testOrder', 'version'])->whereNotNull('chosen_at')->first();
    }

    private function testFinished(?Automation $automation): bool
    {
        return match ($automation?->testOrder?->status) {
            OrderStatus::Cancelled, OrderStatus::ToCall, OrderStatus::ParcelCreated => true,
            OrderStatus::Confirmed => ! $automation->definition()->has('create_parcel'),
            default => false,
        };
    }

    private function courierMissing(?Automation $automation): bool
    {
        return $automation?->definition()->has('create_parcel')
            && ! Connection::courierReady();
    }
}
