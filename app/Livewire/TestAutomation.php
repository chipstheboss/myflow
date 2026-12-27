<?php

namespace App\Livewire;

use App\Automations\Definition;
use App\Automations\Draft;
use App\Automations\Engine;
use App\Automations\TestReport;
use App\Enums\ParcelStatus;
use App\Models\Automation;
use App\Models\Order;
use App\Services\OrderFlow;
use App\Stores\IncomingOrder;
use App\Stores\SimulatedStore;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The seller plays the customer and the delivery company. Everything goes through the same engine
 * as a real order: this page only creates the fake order and says what happened.
 */
#[Layout('components.layout', ['nav' => true])]
class TestAutomation extends Component
{
    #[Locked]
    public int $automationId;

    /** Empty while the seller is preparing the fake order. */
    #[Locked]
    public ?int $orderId = null;

    /** @var array<string, mixed> the fake order. The phone number is not in it, so nobody can type a real one. */
    public array $form = [];

    public function mount(int $automation, SimulatedStore $store)
    {
        $this->automationId = Automation::findOrFail($automation)->id;
        $order = $store->readOrder();
        $this->form = [
            'client' => $order->customerName, 'produit' => $order->items[0]['name'], 'total' => str_replace('.', ',', $order->total),
            'ville' => $order->city, 'adresse' => $order->address,
        ];

        return $this->unfinished();
    }

    public function start(OrderFlow $flow, SimulatedStore $store)
    {
        if ($redirect = $this->unfinished()) {
            return $redirect;
        }
        $this->form = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $this->form);
        $text = fn (int $max) => ['present', 'nullable', 'string', "max:$max"];
        $this->validate([
            'form.client' => $text(100), 'form.produit' => $text(100), 'form.ville' => $text(100), 'form.adresse' => $text(200),
            'form.total' => ['required', 'string', 'regex:/^\d{1,7}([.,]\d{1,2})?$/D'],
        ]);

        $fake = $store->readOrder();
        $total = str_replace(',', '.', $this->form['total']);
        $this->orderId = $flow->startTest(new IncomingOrder(
            $fake->number, (string) $this->form['client'], $fake->customerPhone, (string) $this->form['ville'], (string) $this->form['adresse'], $total,
            [['name' => (string) $this->form['produit'], 'quantity' => 1, 'unit_price' => $total]], true,
        ), $this->automation()->versionToTest())->id;
        $this->dispatch('focus-on', on: 'progress');
    }

    public function change(): void
    {
        $this->orderId = null;
        $this->dispatch('focus-on', on: 'order-form');
    }

    public function reply(string $answer, OrderFlow $flow): void
    {
        match ($answer) {
            'yes', 'no' => $flow->customerReplied($this->order(), $answer === 'yes'),
            'call' => $flow->customerAskedForCall($this->order()),
            default => abort(404),
        };
        $this->dispatch('focus-on', on: 'progress');
    }

    public function silent(Engine $engine): void
    {
        $engine->customerSilent($this->order());
        $this->dispatch('focus-on', on: 'progress');
    }

    public function move(string $status, OrderFlow $flow): void
    {
        $order = $this->order();
        $status = ParcelStatus::tryFrom($status) ?? abort(404);
        // Pressed twice, it moves once.
        if (in_array($status, (new TestReport($order))->moves, true)) {
            $status === ParcelStatus::Created ? $flow->createTestParcel($order) : $flow->moveTestParcel($order, $status);
        }
        $this->dispatch('focus-on', on: 'progress');
    }

    public function render()
    {
        $automation = $this->automation();
        $order = $this->orderId === null ? null : $this->order();

        return view('livewire.test-automation', [
            'automation' => $automation, 'order' => $order, 'report' => $order === null ? null : new TestReport($order),
        ])->title(__('test.title'));
    }

    private function automation(): Automation
    {
        return Automation::with('version')->findOrFail($this->automationId);
    }

    private function order(): Order
    {
        return Order::whereNotNull('test_version_id')->findOrFail($this->orderId);
    }

    /** With a missing text or time, there is nothing to run: the editor shows what to fill in. */
    private function unfinished()
    {
        return Definition::problems(Draft::definition($this->automation()->currentDraft())) === [] ? null
            : $this->redirectRoute('automations.edit', ['automation' => $this->automationId, 'verifier' => 1]);
    }
}
