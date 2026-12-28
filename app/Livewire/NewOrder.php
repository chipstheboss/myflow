<?php

namespace App\Livewire;

use App\Models\Connection;
use App\Services\OrderFlow;
use App\Stores\IncomingOrder;
use App\Support\Phone;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** An order taken by phone or in a message, written by the seller. */
#[Layout('components.layout', ['nav' => true])]
class NewOrder extends Component
{
    /** Decided when the page opens: pressed twice, the button adds one order. */
    #[Locked]
    public string $number = '';

    public string $name = '';

    public string $phone = '';

    public string $city = '';

    public string $address = '';

    public string $product = '';

    public string $quantity = '1';

    public string $total = '';

    public bool $paid = false;

    public bool $start = true;

    public function mount(): void
    {
        $this->number = 'M-'.Str::upper(Str::random(8));
    }

    public function save(OrderFlow $flow)
    {
        foreach (['name', 'phone', 'city', 'address', 'product', 'quantity', 'total'] as $field) {
            $this->$field = trim($this->$field);
        }
        $this->total = (string) preg_replace('/[\s\x{00a0}\x{202f}]/u', '', $this->total);
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:40', self::phoneRule()],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:500'],
            ...self::productRules(),
        ]);
        $total = self::amount($data['total']);
        $quantity = (int) $data['quantity'];

        // Kept as it is if the seller already writes orders here.
        $store = Connection::stores()->first(fn (Connection $one) => $one->company === 'by_hand' && $one->hasAccess()) ?? Connection::addStore('by_hand', Str::random(40));
        $order = $flow->receive(new IncomingOrder(
            $this->number, $data['name'], $data['phone'], $data['city'], $data['address'], $total,
            [['name' => $data['product'], 'quantity' => $quantity, 'unit_price' => number_format((float) $total / $quantity, 2, '.', '')]], false,
            payment: $this->paid ? IncomingOrder::PAID : IncomingOrder::CASH,
        ), $store->id, start: $this->start);
        session()->flash('success', __('stores.new.saved'));

        return $this->redirectRoute('orders.show', $order->id);
    }

    /** @return array<string, list<string>> */
    public static function productRules(): array
    {
        return [
            'product' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'regex:/^[1-9]\d{0,2}$/D'],
            'total' => ['required', 'regex:/^\d{1,7}([.,]\d{1,2})?$/D'],
        ];
    }

    public static function amount(string $total): string
    {
        return number_format((float) str_replace(',', '.', $total), 2, '.', '');
    }

    public static function phoneRule(): \Closure
    {
        return fn ($attribute, $value, $fail) => Phone::clean((string) $value) === null ? $fail(__('validation.custom.shopPhone.regex')) : null;
    }

    public function render()
    {
        return view('livewire.new-order')->title(__('stores.new.title'));
    }
}
