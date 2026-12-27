<?php

namespace App\Livewire;

use App\Enums\ConnectionKind;
use App\Enums\ConnectionState;
use App\Enums\OrderStatus;
use App\Models\Automation;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Seller;
use App\Services\Drivers;
use App\Services\OrderFlow;
use App\Stores\SimulatedStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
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

    public string $courierId = '';

    public string $courierKey = '';

    public string $template = 'confirm_ship';

    public function mount(?int $step = null)
    {
        $seller = $this->seller();
        $this->step = $step ?? $seller->setup_step;

        if ($this->step < 1 || $this->step > $seller->setup_step) {
            return $this->redirectRoute('setup', ['step' => $seller->setup_step]);
        }

        $this->shopName = (string) $seller->shop_name;
        $this->shopCity = (string) $seller->shop_city;
        $this->shopPhone = (string) $seller->shop_phone;
        $this->template = $this->automation()->template ?? 'confirm_ship';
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

    public function checkCourier(Drivers $drivers): void
    {
        $saved = $this->connection(ConnectionKind::OzonExpress);
        $this->courierKey = trim($this->courierKey);
        $this->validate([
            'courierKey' => [$saved ? 'nullable' : 'required', 'string', 'max:255'],
            'courierId' => ['nullable', 'string', 'max:100'],
        ]);

        $credentials = [
            'key' => $this->courierKey !== '' ? $this->courierKey : $saved->credentials['key'],
            'customer_id' => trim($this->courierId) ?: ($saved->credentials['customer_id'] ?? null),
        ];
        // Emptied now, so the page never receives it back.
        $this->reset('courierKey', 'courierId');

        $connection = Connection::updateOrCreate(
            ['kind' => ConnectionKind::OzonExpress],
            ['credentials' => $credentials, 'verified_at' => null, 'problem' => null],
        );

        $courier = $drivers->courier();
        $problem = $courier->check($credentials);
        $problem === null ? $connection->succeeded($courier->isSimulated()) : $connection->failed($problem);
    }

    public function leaveCourier()
    {
        return $this->goOn(4);
    }

    public function saveAutomation()
    {
        $this->validate(['template' => ['required', Rule::in(array_keys(config('myflow.automations')))]]);

        $current = $this->automation();
        if ($current?->template !== $this->template) {
            DB::transaction(function () use ($current) {
                // One first automation: choosing another card replaces it, and it must be tested again.
                $current?->delete();
                Automation::create(['template' => $this->template, 'rules' => config("myflow.automations.{$this->template}")]);
            });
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
            $order = $flow->receive($store->readOrder(), null);
            $automation->update(['test_order_id' => $order->id]);
        });
    }

    public function reply(bool $yes, OrderFlow $flow): void
    {
        if ($order = $this->automation()?->testOrder) {
            $flow->customerReplied($order, $yes);
        }
    }

    public function noReply(OrderFlow $flow): void
    {
        if ($order = $this->automation()?->testOrder) {
            $flow->announce($order, 'no_reply');
        }
    }

    public function activate()
    {
        $automation = $this->automation();
        if (! $this->testFinished($automation) || $this->courierMissing($automation)) {
            return null;
        }

        $automation->update(['active' => true]);
        $this->seller()->update(['setup_completed_at' => $this->seller()->setup_completed_at ?? now()]);
        session()->flash('success', __('setup.test.activated'));

        return $this->redirectRoute('home');
    }

    public function render()
    {
        $automation = $this->automation();
        $order = $this->step === 5 ? $automation?->testOrder?->load('steps') : null;

        $store = $this->connection(ConnectionKind::Ellectroma);
        $courier = $this->connection(ConnectionKind::OzonExpress);

        return view('livewire.setup', [
            'reached' => $this->seller()->setup_step,
            // A skipped step keeps its number instead of a tick.
            'done' => array_keys(array_filter([
                1 => $this->seller()->shop_name !== null,
                2 => $store?->state() === ConnectionState::Connected,
                3 => $courier?->state() === ConnectionState::Connected,
                4 => $automation !== null,
                5 => (bool) $automation?->active,
            ])),
            'store' => $store,
            'courier' => $courier,
            'automation' => $automation,
            'order' => $order,
            'finished' => $this->testFinished($automation),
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
        return Automation::with('testOrder')->oldest('id')->first();
    }

    private function testFinished(?Automation $automation): bool
    {
        return match ($automation?->testOrder?->status) {
            OrderStatus::Cancelled, OrderStatus::ToCall, OrderStatus::ParcelCreated => true,
            OrderStatus::Confirmed => $automation->actionsFor('confirmed') === [],
            default => false,
        };
    }

    private function courierMissing(?Automation $automation): bool
    {
        return $automation?->needsCourier()
            && $this->connection(ConnectionKind::OzonExpress)?->state() !== ConnectionState::Connected;
    }
}
