<?php

namespace App\Livewire;

use App\Automations\Engine;
use App\Couriers\Couriers;
use App\Enums\OrderStatus;
use App\Models\Alert;
use App\Models\AutomationRun;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Parcel;
use App\Reports\Journey;
use App\Reports\RunStory;
use App\Services\OrderFlow;
use App\Services\ParcelTracker;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One order: where it is, what happened, and what the seller can do now. */
#[Layout('components.layout', ['nav' => true])]
class OrderPage extends Component
{
    #[Locked]
    public int $orderId;

    #[Locked]
    public string $news = '';

    #[Locked]
    public bool $bad = false;

    public string $tracking = '';

    public bool $correcting = false;

    public string $name = '';

    public string $phone = '';

    public string $city = '';

    public string $address = '';

    public bool $changing = false;

    public string $product = '';

    public string $quantity = '1';

    public string $total = '';

    public function mount(int $order): void
    {
        $this->orderId = Order::fromStore()->findOrFail($order)->id;
        if (request()->boolean('corriger')) {
            $this->openCorrection();
        }
    }

    public function confirm(OrderFlow $flow): void
    {
        $this->say($flow->confirm($this->order()), 'confirmed');
    }

    public function cancel(OrderFlow $flow): void
    {
        $this->say($flow->cancel($this->order()), 'cancelled');
    }

    /** An imported order left alone until now. */
    public function automate(OrderFlow $flow): void
    {
        $this->say($flow->automate($this->order()), 'automated');
    }

    public function openCorrection(): void
    {
        $order = $this->order();
        [$this->name, $this->phone, $this->city, $this->address] = [$order->customer_name, $order->customer_phone, $order->city, $order->address];
        $this->correcting = true;
        $this->resetValidation();
        $this->dispatch('focus-on', on: 'name');
    }

    public function correct(OrderFlow $flow): void
    {
        foreach (['name', 'phone', 'city', 'address'] as $field) {
            $this->$field = trim($this->$field);
        }
        $this->validate([
            'name' => ['required', 'string', 'max:100'], 'phone' => ['required', 'string', 'max:40', NewOrder::phoneRule()],
            'city' => ['required', 'string', 'max:100'], 'address' => ['required', 'string', 'max:500'],
        ]);
        $this->say($flow->correct($this->order(), $this->name, $this->phone, $this->city, $this->address), 'corrected');
        $this->correcting = false;
    }

    /** Empty product: the seller writes what the customer chose instead. */
    public function openChange(): void
    {
        [$this->product, $this->quantity, $this->total] = ['', '1', str_replace('.', ',', (string) $this->order()->total)];
        $this->changing = true;
        $this->resetValidation();
        $this->dispatch('focus-on', on: 'product');
    }

    public function changeProduct(OrderFlow $flow): void
    {
        $this->product = trim($this->product);
        $this->quantity = trim($this->quantity);
        $this->total = (string) preg_replace('/[\s\x{00a0}\x{202f}]/u', '', $this->total);
        $data = $this->validate(NewOrder::productRules());
        $this->say($flow->changeProduct($this->order(), $data['product'], (int) $data['quantity'], NewOrder::amount($data['total'])), 'product_changed');
        $this->changing = false;
    }

    public function pay(bool $paid, OrderFlow $flow): void
    {
        $this->say($flow->markPaid($this->order(), $paid), $paid ? 'paid' : 'unpaid');
    }

    /** @param bool $checked the seller looked at the company: the parcel is not there */
    public function retry(int $run, bool $checked, Engine $engine): void
    {
        $this->say($engine->retry($this->order(), $run, $checked), 'retried');
    }

    /** The seller looked at the company: the parcel is there. */
    public function found(ParcelTracker $tracker): void
    {
        $this->tracking = trim($this->tracking);
        $this->validate(['tracking' => ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-_\/.]{3,39}$/D', function ($attribute, $value, $fail) {
            $company = Parcel::where('order_id', $this->orderId)->value('company');
            if (Parcel::where(['company' => $company, 'tracking_number' => $value])->exists()) {
                $fail(__('order.check.taken'));
            }
        }]], ['tracking.required' => __('order.check.required'), 'tracking.regex' => __('order.check.format')]);
        $this->say($tracker->foundBySeller($this->order(), $this->tracking), 'found');
        $this->tracking = '';
    }

    public function done(int $alert): void
    {
        Alert::where('order_id', $this->orderId)->findOrFail($alert)->update(['done_at' => now()]);
    }

    public function render(Engine $engine, Couriers $couriers)
    {
        $order = $this->order()->load(['steps', 'parcel', 'connection', 'messages', 'alerts' => fn ($query) => $query->whereNull('done_at')]);
        $stories = AutomationRun::with(['version', 'automation'])->where('order_id', $order->id)->oldest('id')->get()->map(fn ($run) => new RunStory($order, $run));
        $retry = $stories->first(fn (RunStory $story) => $engine->canRetry($order, $story->run))?->run;

        return view('livewire.order-page', [
            'order' => $order,
            'journey' => new Journey($order),
            'company' => $order->parcel === null ? null : ($couriers->find($order->parcel->company)?->name() ?? $order->parcel->company),
            'stories' => $stories,
            'retry' => $retry,
            'mustCheck' => $retry?->reason === 'uncertain' && $engine->sellerMustCheck($order),
            'canConfirm' => in_array($order->status, [OrderStatus::Received, OrderStatus::AwaitingReply, OrderStatus::ToCall], true),
            'canCancel' => $order->status->canBecome(OrderStatus::Cancelled),
            // Once a parcel exists, the company already has the address.
            'canCorrect' => ! in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Delivered, OrderStatus::Returned], true) && $order->parcel === null,
            'canAutomate' => ! $order->automated && $order->status === OrderStatus::Received,
            // Look again soon while the automations have something left to do.
            'working' => $stories->contains(fn (RunStory $story) => $story->working()) || OrderEvent::where('order_id', $order->id)->whereNull('processed_at')->exists(),
            // Said by the history: the message itself does not know.
            'simulated' => $order->steps->whereNotNull('text')->where('simulated', true)->pluck('text')->all(),
        ])->title(__('order.title', ['number' => $order->number]));
    }

    private function order(): Order
    {
        return Order::fromStore()->findOrFail($this->orderId);
    }

    /** The order may have moved since the page was shown. */
    private function say(bool $worked, string $news): void
    {
        $this->bad = ! $worked;
        $this->news = __($worked ? "order.news.$news" : 'order.news.moved');
        $this->dispatch('focus-on', on: 'news');
    }
}
